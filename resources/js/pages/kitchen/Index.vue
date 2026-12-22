<script setup lang="ts">
import { Head, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { realtimeEcho } from '@/bootstrap/echo';
import StaffIcon from '@/components/StaffIcon.vue';
import { formatDateTime, formatElapsed } from '@/lib/datetime';
import { getJson, HttpError, patchJson } from '@/lib/http';
import type {
    BranchOpeningStatus,
    BranchOption,
    BranchSummary,
    PosOrder,
} from '@/lib/order';
import { isLate, shouldRing, type RealtimeNotification } from '@/lib/realtime';
import { playBeep, unlockAudio } from '@/lib/sound';
import { channelLabel } from '@/lib/status';

type KitchenStatus =
    | 'queued'
    | 'accepted'
    | 'preparing'
    | 'ready'
    | 'completed';

const props = defineProps<{
    branch: BranchSummary | null;
    branch_schedule: BranchOpeningStatus | null;
    branches: BranchOption[];
    canChooseBranch: boolean;
    kitchenLateMinutes: number;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);

const activeColumns = [
    {
        tone: 'text-lime-accent',
        label: 'Baru',
        statuses: ['queued'],
        empty: 'Belum ada pesanan baru.',
    },
    {
        tone: 'text-kitchen-preparing',
        label: 'Dimasak',
        statuses: ['accepted', 'preparing'],
        empty: 'Belum ada pesanan yang dimasak.',
    },
    {
        tone: 'text-kitchen-ready',
        label: 'Siap',
        statuses: ['ready'],
        empty: 'Belum ada pesanan siap disajikan.',
    },
];
const historyColumns = [
    {
        tone: 'text-white',
        label: 'Selesai',
        statuses: ['completed'],
        empty: 'Belum ada pesanan selesai.',
    },
];

const nextActions: Record<
    string,
    { status: KitchenStatus; label: string; tone: string }
> = {
    queued: {
        status: 'accepted',
        label: 'Terima pesanan',
        tone: 'bg-lime-accent',
    },
    accepted: {
        status: 'preparing',
        label: 'Mulai masak',
        tone: 'bg-kitchen-accepted',
    },
    preparing: {
        status: 'ready',
        label: 'Siap disajikan',
        tone: 'bg-kitchen-preparing',
    },
    ready: {
        status: 'completed',
        label: 'Selesaikan',
        tone: 'bg-kitchen-ready',
    },
};

function jumpToQueue(label: string) {
    document
        .getElementById('queue-' + label)
        ?.scrollIntoView({ block: 'start' });
}

const board = ref<HTMLElement | null>(null);
const canFullscreen = document.fullscreenEnabled;
const fullscreen = ref(false);
const fullscreenError = ref('');

function syncFullscreen() {
    fullscreen.value = document.fullscreenElement === board.value;
}

async function toggleFullscreen() {
    fullscreenError.value = '';
    try {
        if (fullscreen.value) {
            await document.exitFullscreen();
        } else {
            await board.value?.requestFullscreen();
        }
    } catch {
        fullscreenError.value =
            'Browser tidak dapat mengubah mode layar penuh.';
    }
}

const showHistory = ref(false);
const orders = ref<PosOrder[]>([]);
const loading = ref(true);
const error = ref('');
const offline = ref(!navigator.onLine);
const lastSync = ref(Date.now());
const audioMessage = ref('');
function connectionChanged() {
    offline.value = !navigator.onLine;
    if (!offline.value) void loadOrders();
}
async function testSound() {
    const ready = await unlockAudio();
    if (ready) playBeep();
    audioMessage.value = ready
        ? 'Jika tidak terdengar, periksa volume perangkat.'
        : 'Izinkan suara di pengaturan browser lalu coba lagi.';
}
const actionError = ref('');
const transitioningId = ref<number | null>(null);
const newOrderIds = ref(new Set<number>());
const branchSelect = ref<number | null>(
    props.branch?.id ?? props.branches[0]?.id ?? null,
);

const soundOn = ref(sessionStorage.getItem('pf_kitchen_muted') !== '1');
const seen = new Set<string>(
    sessionStorage.getItem('pf_kitchen_seen')?.split(',').filter(Boolean) ?? [],
);
const now = ref(Date.now());

let pollTimer: number | undefined;
let requestId = 0;
let loadingSince = 0;
let newOrderTimer: number | undefined;
let nowTimer: number | undefined;
let realtimeChannel: string | null = null;
let unbindConnection: (() => void) | null = null;

const columns = computed(() =>
    (showHistory.value ? historyColumns : activeColumns).map((column) => ({
        ...column,
        orders: orders.value.filter((order) =>
            column.statuses.includes(order.status),
        ),
    })),
);

const isOpen = computed(() => props.branch_schedule?.is_open ?? false);
usePoll(60_000, { only: ['branch_schedule'] });
function itemLate(order: PosOrder, minutes?: number | null): boolean {
    return (
        !showHistory.value &&
        isLate(
            order.accepted_at ?? order.created_at,
            now.value,
            minutes ?? props.kitchenLateMinutes,
        )
    );
}

const lateIds = computed(
    () =>
        new Set(
            orders.value
                .filter(
                    (order) =>
                        order.status !== 'completed' &&
                        (order.items.length
                            ? order.items.some((item) =>
                                  itemLate(order, item.kitchen_minutes),
                              )
                            : itemLate(order)),
                )
                .map((order) => order.id),
        ),
);

async function loadOrders(initial = false): Promise<void> {
    const currentRequest = ++requestId;
    const branch = props.branch;

    if (!branch) {
        orders.value = [];
        loading.value = false;
        return;
    }

    loadingSince = Date.now();
    if (initial) {
        loading.value = true;
    }

    try {
        const data = await getJson<{ orders: PosOrder[] }>(
            `/kitchen/orders?branch=${branch.id}&status=${showHistory.value ? 'completed' : 'active'}`,
        );

        if (currentRequest !== requestId) {
            return;
        }

        if (!initial) {
            const previousIds = new Set(orders.value.map((order) => order.id));
            let discovered = false;

            for (const order of data.orders) {
                if (order.status === 'queued' && !previousIds.has(order.id)) {
                    newOrderIds.value.add(order.id);

                    // Polling juga harus berbunyi: WebSocket bisa putus (mis. wifi dapur).
                    // `seen` mencegah bunyi ganda saat realtime dan polling sama-sama aktif.
                    if (
                        soundOn.value &&
                        document.visibilityState === 'visible' &&
                        shouldRing(
                            {
                                kind: 'payment',
                                order_number: order.order_number,
                                branch_id: branch.id,
                                created_at: null,
                                accepted_at: null,
                            },
                            seen,
                        )
                    ) {
                        seen.add(order.order_number);
                        sessionStorage.setItem(
                            'pf_kitchen_seen',
                            [...seen].join(','),
                        );
                        discovered = true;
                    }
                }
            }

            if (discovered) {
                playBeep();
            }

            if (newOrderIds.value.size > 0) {
                window.clearTimeout(newOrderTimer);
                newOrderTimer = window.setTimeout(() => {
                    newOrderIds.value.clear();
                }, 4000);
            }
        }

        lastSync.value = Date.now();
        orders.value = data.orders;
        error.value = '';
    } catch (caught) {
        if (currentRequest !== requestId) {
            return;
        }

        error.value =
            caught instanceof HttpError
                ? caught.firstError()
                : 'Gagal memuat pesanan. Mencoba lagi...';
    } finally {
        if (currentRequest === requestId) {
            loadingSince = 0;
            loading.value = false;
        }
    }
}

function selectView(history: boolean): void {
    if (showHistory.value === history) {
        return;
    }

    showHistory.value = history;
    orders.value = [];
    error.value = '';
    actionError.value = '';
    newOrderIds.value.clear();
    loading.value = true;
    void loadOrders(true);
}

async function advance(order: PosOrder, event: MouseEvent): Promise<void> {
    const trigger = event.currentTarget;
    if (transitioningId.value !== null) {
        return;
    }

    const action = nextActions[order.status];

    if (!action) {
        return;
    }

    transitioningId.value = order.id;
    actionError.value = '';

    try {
        await patchJson(`/kitchen/orders/${order.id}/status`, {
            status: action.status,
        });
        await loadOrders();
        await nextTick();
        if (
            document.activeElement === document.body ||
            document.activeElement === trigger
        ) {
            document.getElementById(`kitchen-order-${order.id}`)?.focus();
        }
    } catch (caught) {
        actionError.value =
            caught instanceof HttpError
                ? caught.firstError()
                : 'Gagal memperbarui pesanan. Coba lagi.';
    } finally {
        transitioningId.value = null;
    }
}

function changeBranch(): void {
    if (branchSelect.value === null) {
        return;
    }

    router.get(
        '/kitchen',
        { branch: branchSelect.value },
        { preserveState: false, preserveScroll: true, replace: true },
    );
}

function logout(): void {
    router.post('/logout');
}

function toggleSound(): void {
    soundOn.value = !soundOn.value;
    sessionStorage.setItem('pf_kitchen_muted', soundOn.value ? '0' : '1');

    if (soundOn.value) {
        void testSound();
    }
}

function onRealtime(payload: RealtimeNotification): void {
    if (payload.branch_id !== props.branch?.id) {
        return;
    }

    if (shouldRing(payload, seen)) {
        seen.add(payload.order_number);
        sessionStorage.setItem('pf_kitchen_seen', [...seen].join(','));

        if (soundOn.value && document.visibilityState === 'visible') {
            playBeep();
        }
    }

    void loadOrders();
}

function connectRealtime(): void {
    const echo = realtimeEcho();
    const branch = props.branch;

    if (!echo || !branch) {
        // fallback: polling 5 detik di onMounted tetap jalan
        return;
    }

    realtimeChannel = `kitchen.${branch.id}`;

    echo.private(realtimeChannel)
        // prefix titik wajib: broadcastAs() server memakai nama polos,
        // tanpa titik echo menambahkan namespace App\Events
        .listen('.order-created', onRealtime)
        .listen('.order-status-changed', onRealtime)
        .listen('.order-payment-changed', onRealtime);

    unbindConnection = echo.connector.onConnectionChange((status) => {
        if (status === 'connected') {
            void loadOrders();
        }
    });
}

onMounted(() => {
    document.addEventListener('fullscreenchange', syncFullscreen);
    // browser menahan AudioContext sampai gestur pertama; tanpa ini beep pertama dibuang
    window.addEventListener('pointerdown', unlockAudio, { once: true });
    void loadOrders(true);
    pollTimer = window.setInterval(() => {
        if (
            !offline.value &&
            transitioningId.value === null &&
            Date.now() - loadingSince > 15000
        ) {
            void loadOrders();
        }
    }, 5000);
    nowTimer = window.setInterval(() => {
        now.value = Date.now();
    }, 10_000);
    window.addEventListener('offline', connectionChanged);
    window.addEventListener('online', connectionChanged);
    connectRealtime();
});

onUnmounted(() => {
    document.removeEventListener('fullscreenchange', syncFullscreen);
    window.removeEventListener('offline', connectionChanged);
    window.removeEventListener('online', connectionChanged);
    window.removeEventListener('pointerdown', unlockAudio);
    window.clearInterval(pollTimer);
    window.clearTimeout(newOrderTimer);
    window.clearInterval(nowTimer);
    unbindConnection?.();

    if (realtimeChannel !== null) {
        realtimeEcho()?.leave(realtimeChannel);
    }
});
</script>

<template>
    <Head title="Dapur" />
    <div
        ref="board"
        class="kitchen flex h-dvh flex-col overflow-y-auto bg-board text-white md:overflow-hidden"
    >
        <header class="shrink-0 border-b border-white/15 bg-forest">
            <div
                class="flex flex-wrap items-center gap-x-4 gap-y-1 px-3 py-2 lg:px-5"
            >
                <div class="flex items-center gap-3">
                    <Link
                        href="/"
                        class="hidden text-xl font-semibold tracking-tight whitespace-nowrap hover:underline xl:block"
                        >Pizza <span class="text-lime-accent">Fuzta</span></Link
                    >
                    <h1
                        class="flex items-center gap-2 text-lg font-semibold xl:border-l xl:border-white/25 xl:pl-4"
                    >
                        <StaffIcon
                            name="kitchen"
                            class="text-lime-accent"
                        />Dapur
                    </h1>
                </div>
                <div
                    v-if="branch || branches.length"
                    class="order-1 flex w-full min-w-0 items-center justify-between gap-2 sm:order-none sm:block sm:w-auto sm:flex-1"
                >
                    <select
                        v-if="canChooseBranch && branches.length"
                        aria-label="Cabang"
                        v-model="branchSelect"
                        @change="changeBranch"
                        class="min-h-11 max-w-full min-w-0 bg-forest text-sm font-semibold"
                    >
                        <option
                            v-for="option in branches"
                            :key="option.id"
                            :value="option.id"
                        >
                            {{ option.name }}
                        </option>
                    </select>
                    <p v-else class="truncate text-sm font-semibold">
                        {{ branch?.name }}
                    </p>
                    <p
                        v-if="branch"
                        class="shrink-0 text-xs"
                        :class="
                            isOpen
                                ? 'text-kitchen-success-text'
                                : 'text-kitchen-danger-text'
                        "
                    >
                        {{ isOpen ? 'Buka' : 'Tutup' }}
                        <template
                            v-if="
                                branch_schedule &&
                                !branch_schedule.is_closed_all_day
                            "
                        >
                            · {{ branch_schedule.opens_at }}–{{
                                branch_schedule.closes_at
                            }}
                            WIB
                        </template>
                    </p>
                </div>
                <div
                    class="order-last flex w-full items-center gap-4 border-t border-white/10 sm:order-none sm:w-auto sm:border-0"
                    role="group"
                    aria-label="Tampilan pesanan"
                >
                    <button
                        v-for="view in [
                            { history: false, label: 'Pesanan aktif' },
                            { history: true, label: 'Riwayat' },
                        ]"
                        :key="view.label"
                        type="button"
                        :aria-pressed="showHistory === view.history"
                        class="min-h-11 border-b-2 border-transparent text-sm font-semibold text-white/75 hover:text-white aria-pressed:border-lime-accent aria-pressed:text-lime-accent"
                        @click="selectView(view.history)"
                    >
                        {{ view.label }}
                    </button>
                    <span
                        v-if="!showHistory && lateIds.size"
                        class="text-sm font-semibold text-kitchen-danger-text"
                        >{{ lateIds.size }} terlambat</span
                    >
                </div>
                <div
                    class="ml-auto flex items-center gap-1 sm:border-l sm:border-white/20 sm:pl-3"
                >
                    <button
                        type="button"
                        :aria-pressed="soundOn"
                        :aria-label="
                            soundOn ? 'Matikan suara' : 'Nyalakan suara'
                        "
                        :title="soundOn ? 'Matikan suara' : 'Nyalakan suara'"
                        class="tool"
                        :class="soundOn ? 'text-lime-accent' : 'text-white/70'"
                        @click="toggleSound"
                    >
                        <StaffIcon :name="soundOn ? 'sound' : 'muted'" /><span
                            class="hidden lg:inline"
                            >{{ soundOn ? 'Suara aktif' : 'Suara mati' }}</span
                        >
                    </button>
                    <button
                        v-if="canFullscreen"
                        type="button"
                        :aria-pressed="fullscreen"
                        :title="
                            fullscreen ? 'Keluar layar penuh' : 'Layar penuh'
                        "
                        class="tool"
                        @click="toggleFullscreen"
                    >
                        <StaffIcon
                            :name="fullscreen ? 'shrink' : 'expand'"
                        /><span class="hidden lg:inline">{{
                            fullscreen ? 'Keluar layar penuh' : 'Layar penuh'
                        }}</span>
                    </button>
                    <button
                        type="button"
                        popovertarget="kitchen-menu"
                        class="tool"
                        aria-label="Menu dapur"
                    >
                        <StaffIcon name="menu" />
                    </button>
                    <nav
                        id="kitchen-menu"
                        popover
                        class="fixed top-15 right-3 bottom-auto left-auto z-30 m-0 w-60 border border-white/25 bg-forest p-2 text-sm text-white shadow-xl"
                        aria-label="Menu dapur"
                    >
                        <p class="border-b border-white/15 p-3 text-white/75">
                            {{ user?.name }}
                        </p>
                        <button type="button" @click="testSound">
                            Uji suara pesanan
                        </button>
                        <p v-if="audioMessage" class="px-3 pb-3" role="status">
                            {{ audioMessage }}
                            {{ soundOn ? '' : 'Notifikasi masih dimatikan.' }}
                        </p>
                        <Link href="/kitchen/stock">Stok</Link>
                        <Link href="/kitchen/purchases">Terima barang</Link>
                        <Link v-if="user?.role === 'owner'" href="/admin"
                            >Admin</Link
                        >
                        <button type="button" @click="logout">Keluar</button>
                        <p
                            class="border-t border-white/15 p-3 text-xs text-white/75"
                        >
                            Pembaruan otomatis tiap 5 detik
                        </p>
                    </nav>
                </div>
            </div>
        </header>
        <main
            class="flex shrink-0 flex-col gap-3 px-3 pb-4 md:min-h-0 md:flex-1 lg:px-5"
        >
            <p
                v-if="branch && (offline || error || now - lastSync > 15000)"
                role="alert"
                class="sticky top-0 z-20 bg-board py-2 font-semibold text-kitchen-danger-text"
            >
                {{
                    offline
                        ? 'Internet terputus.'
                        : error || 'Pesanan belum diperbarui.'
                }}
                Daftar ini mungkin belum lengkap.
                <button
                    v-if="!offline"
                    type="button"
                    class="ml-2 min-h-12 underline"
                    @click="loadOrders()"
                >
                    Perbarui sekarang
                </button>
            </p>
            <p
                v-if="actionError || fullscreenError"
                role="alert"
                class="sticky top-0 z-20 bg-board py-2 font-semibold text-kitchen-danger-text"
            >
                {{ actionError || fullscreenError }}
            </p>
            <div
                v-if="loading"
                role="status"
                aria-label="Memuat pesanan"
                class="grid gap-4 pt-4 md:grid-cols-3"
            >
                <div
                    v-for="i in 3"
                    :key="i"
                    class="h-60 rounded-lg bg-white/5 motion-safe:animate-pulse"
                />
            </div>
            <div v-else-if="!branch" class="py-16 text-center">
                <p class="text-xl font-bold">Cabang belum tersedia.</p>
                <p class="mt-2 text-white/75">
                    Pilih cabang aktif terlebih dahulu.
                </p>
            </div>
            <div
                v-else-if="!error || orders.length"
                class="grid min-h-0 flex-1 gap-x-4 md:grid-rows-1 lg:gap-x-5"
                :class="{ 'md:grid-cols-3': !showHistory }"
            >
                <section
                    v-for="column in columns"
                    :key="column.label"
                    class="flex min-h-0 min-w-0 flex-col"
                    :aria-label="column.label"
                    :id="'queue-' + column.label"
                >
                    <h2
                        class="sticky top-0 z-10 flex min-h-15 shrink-0 items-center gap-3 border-b border-white/15 bg-board text-lg font-semibold md:static"
                    >
                        <span
                            class="size-2.5 rounded-full bg-current"
                            :class="column.tone"
                        />
                        {{ column.label }}
                        <span
                            class="ml-auto text-xl font-semibold tabular-nums"
                            :class="column.tone"
                            >{{ column.orders.length }}</span
                        >
                    </h2>
                    <p
                        v-if="!column.orders.length"
                        class="py-8 text-center text-sm text-white/65"
                    >
                        {{ column.empty }}
                    </p>
                    <div
                        v-else
                        class="queue grid min-h-0 content-start gap-3 py-3 md:overflow-y-auto md:overscroll-contain"
                        tabindex="0"
                        :aria-label="'Antrean ' + column.label"
                        role="group"
                        :class="{
                            'md:grid-cols-2 xl:grid-cols-3': showHistory,
                        }"
                    >
                        <article
                            v-for="order in column.orders"
                            :key="order.id"
                            :id="'kitchen-order-' + order.id"
                            tabindex="-1"
                            class="flex min-w-0 scroll-mt-16 flex-col rounded-lg border bg-ticket p-4 wrap-anywhere focus-visible:-outline-offset-2 md:scroll-mt-2 md:p-3 lg:p-4"
                            :class="
                                newOrderIds.has(order.id)
                                    ? 'border-lime-accent ring-2 ring-lime-accent/50 ring-inset'
                                    : lateIds.has(order.id)
                                      ? 'border-kitchen-danger-text/70'
                                      : 'border-white/15'
                            "
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <h3
                                    class="text-3xl font-bold tracking-tight tabular-nums"
                                >
                                    #{{ order.order_number.split('-').at(-1) }}
                                </h3>
                                <div
                                    v-if="!showHistory"
                                    class="flex flex-wrap items-center gap-1.5 font-semibold tabular-nums"
                                    :class="
                                        lateIds.has(order.id)
                                            ? 'text-kitchen-danger-text'
                                            : 'text-white/85'
                                    "
                                >
                                    <StaffIcon name="shift" />
                                    {{
                                        formatElapsed(
                                            order.accepted_at ??
                                                order.created_at,
                                        )
                                    }}
                                    <span
                                        v-if="lateIds.has(order.id)"
                                        class="text-sm"
                                        >Terlambat</span
                                    >
                                </div>
                            </div>
                            <p class="mt-1 font-semibold">
                                {{ channelLabel(order.channel)
                                }}<span v-if="order.table_number">
                                    · Meja {{ order.table_number }}</span
                                ><span
                                    v-if="order.customer_name"
                                    class="font-normal text-white/80"
                                >
                                    · {{ order.customer_name }}</span
                                >
                            </p>
                            <div
                                class="mt-1 flex flex-wrap items-center justify-between gap-x-2 text-base text-white/85"
                            >
                                <span>{{ order.order_number }}</span>
                                <span v-if="showHistory">{{
                                    formatDateTime(order.created_at)
                                }}</span>
                                <span
                                    v-else-if="
                                        order.status === 'accepted' ||
                                        order.status === 'preparing'
                                    "
                                    class="text-sm font-semibold"
                                    :class="
                                        order.status === 'accepted'
                                            ? 'text-kitchen-accepted'
                                            : 'text-kitchen-preparing'
                                    "
                                    >{{
                                        order.status === 'accepted'
                                            ? 'Diterima'
                                            : 'Disiapkan'
                                    }}</span
                                >
                            </div>
                            <ul
                                class="mt-3 space-y-3 border-t border-white/15 pt-3"
                            >
                                <li
                                    v-for="item in order.items"
                                    :key="item.id"
                                    class="flex items-start gap-3 text-xl leading-snug 2xl:text-2xl"
                                >
                                    <span
                                        class="min-w-7 shrink-0 font-bold text-lime-accent"
                                        >{{ item.quantity }}×</span
                                    >
                                    <div class="min-w-0">
                                        <p class="font-semibold">
                                            {{ item.product_name }}
                                            <span
                                                v-if="!showHistory"
                                                class="block text-base"
                                                :class="
                                                    itemLate(
                                                        order,
                                                        item.kitchen_minutes,
                                                    )
                                                        ? 'text-kitchen-danger-text'
                                                        : 'text-white/75'
                                                "
                                            >
                                                {{
                                                    itemLate(
                                                        order,
                                                        item.kitchen_minutes,
                                                    )
                                                        ? 'Terlambat'
                                                        : 'Target'
                                                }}
                                                ·
                                                {{
                                                    item.kitchen_minutes ??
                                                    kitchenLateMinutes
                                                }}
                                                menit
                                            </span>
                                        </p>
                                        <p
                                            v-if="item.variant_name"
                                            class="text-base text-white/80"
                                        >
                                            {{ item.variant_name }}
                                        </p>
                                        <p
                                            v-for="(
                                                modifier, index
                                            ) in item.modifiers"
                                            :key="index"
                                            class="text-base text-white/80"
                                        >
                                            + {{ modifier.modifier_name }}
                                        </p>
                                        <p v-if="item.note" class="note">
                                            Catatan item: {{ item.note }}
                                        </p>
                                    </div>
                                </li>
                            </ul>
                            <p v-if="order.note" class="note">
                                Catatan: {{ order.note }}
                            </p>
                            <div class="mt-auto pt-4">
                                <button
                                    v-if="nextActions[order.status]"
                                    type="button"
                                    class="min-h-14 w-full rounded-md px-3 text-xl font-bold text-board transition hover:brightness-110 focus-visible:outline-white active:brightness-90 disabled:cursor-not-allowed disabled:opacity-60"
                                    :class="nextActions[order.status].tone"
                                    :disabled="
                                        offline || transitioningId !== null
                                    "
                                    @click="advance(order, $event)"
                                >
                                    {{
                                        transitioningId === order.id
                                            ? 'Menyimpan...'
                                            : nextActions[order.status].label
                                    }}
                                </button>
                                <p
                                    v-else
                                    class="border-t border-white/15 pt-3 text-kitchen-success-text"
                                >
                                    Pesanan selesai.
                                </p>
                            </div>
                        </article>
                    </div>
                </section>
            </div>
        </main>
        <nav
            v-if="branch && !showHistory && !loading"
            aria-label="Pintasan antrean"
            class="sticky bottom-0 z-20 mt-auto flex shrink-0 border-t border-white/20 bg-forest md:hidden"
        >
            <button
                v-for="column in columns"
                :key="column.label"
                type="button"
                class="flex min-h-14 flex-1 items-center justify-center gap-2 text-sm font-semibold hover:bg-white/10"
                @click="jumpToQueue(column.label)"
            >
                {{ column.label }}
                <span :class="column.tone">{{ column.orders.length }}</span>
            </button>
        </nav>
    </div>
</template>
<style scoped>
@reference "../../../css/app.css";
@media (forced-colors: none) {
    .kitchen,
    .queue {
        scrollbar-width: none;
    }
    .kitchen::-webkit-scrollbar,
    .queue::-webkit-scrollbar {
        display: none;
    }
}
.kitchen :is(button:enabled, select) {
    cursor: pointer;
}
.tool {
    @apply inline-flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-md px-2 text-sm font-semibold hover:bg-white/10;
}
#kitchen-menu :is(a, button) {
    @apply flex min-h-12 w-full items-center px-3 hover:bg-white/10;
}
.note {
    @apply mt-2 border-l-2 border-kitchen-preparing bg-kitchen-preparing/10 px-3 py-2 text-base font-semibold text-kitchen-preparing;
}
</style>
