<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Money from '@/components/Money.vue';
import ShiftReportTable, {
    type ShiftRow,
    type DailyRow,
} from '@/components/shifts/ShiftReportTable.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import type { BranchOption } from '@/lib/order';

type PaginatedShifts = {
    data: ShiftRow[];
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type ShiftView = 'shifts' | 'daily' | 'performance';
type PerformanceRow = {
    branch_id: number;
    branch_name: string | null;
    user_id: number;
    cashier_name: string | null;
    shift_count: number;
    paid_transaction_count: number;
    variance_shift_count: number;
    cash_over_total: number;
    cash_short_total: number;
    unreconciled_count: number;
    post_close_refund_total: number;
};

type Filters = {
    from: string;
    to: string;
    branch: number | null;
    user: number | null;
    status: string | null;
};

const props = defineProps<{
    view: ShiftView;
    performance: PerformanceRow[] | null;
    filters: Filters;
    branches: BranchOption[];
    users: { id: number; name: string }[];
    shifts: PaginatedShifts | null;
    daily: { rows: DailyRow[] } | null;
}>();

const filter = ref<Filters>({ ...props.filters });

const tabs = [
    { view: 'shifts', label: 'Per shift' },
    { view: 'daily', label: 'Ringkasan harian' },
    { view: 'performance', label: 'Kinerja kasir' },
] as const;
const pending = ref(false);
const invalidPeriod = computed(() =>
    Boolean(
        filter.value.from &&
        filter.value.to &&
        filter.value.from > filter.value.to,
    ),
);

function apply(view = props.view): void {
    if (invalidPeriod.value || pending.value) return;
    router.get(
        '/admin/shifts',
        {
            view,
            from: filter.value.from || undefined,
            to: filter.value.to || undefined,
            branch: filter.value.branch || undefined,
            user: filter.value.user || undefined,
            status:
                view === 'shifts'
                    ? filter.value.status || undefined
                    : undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                pending.value = true;
            },
            onFinish: () => {
                pending.value = false;
            },
        },
    );
}

function shiftListLink(row: PerformanceRow): string {
    const params = new URLSearchParams({
        view: 'shifts',
        branch: String(row.branch_id),
        user: String(row.user_id),
    });
    if (props.filters.from) params.set('from', props.filters.from);
    if (props.filters.to) params.set('to', props.filters.to);
    return `/admin/shifts?${params}`;
}
</script>

<template>
    <Head title="Shift" />
    <StaffLayout>
        <div class="space-y-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-ink">Shift</h1>
                    <p class="mt-1 text-sm text-muted">
                        Rekap kas per shift dan ringkasan harian.
                    </p>
                </div>
                <div
                    class="flex flex-wrap gap-2"
                    aria-label="Jenis laporan shift"
                >
                    <button
                        v-for="tab in tabs"
                        :key="tab.view"
                        type="button"
                        class="min-h-12 rounded-xl px-4 text-sm font-semibold"
                        :class="
                            view === tab.view
                                ? 'bg-brand text-white'
                                : 'border border-line bg-white text-ink'
                        "
                        :aria-pressed="view === tab.view"
                        :disabled="pending"
                        @click="apply(tab.view)"
                    >
                        {{ tab.label }}
                    </button>
                </div>
            </div>

            <form
                class="grid gap-3 rounded-2xl border border-line bg-white p-4 min-[370px]:grid-cols-2 sm:grid-cols-3 xl:grid-cols-6"
                @submit.prevent="apply()"
            >
                <input
                    v-model="filter.from"
                    type="date"
                    class="min-h-12 w-full min-w-0 rounded-xl border border-line px-2 text-sm sm:px-3"
                    aria-label="Dari tanggal"
                />
                <input
                    v-model="filter.to"
                    type="date"
                    class="min-h-12 w-full min-w-0 rounded-xl border border-line px-2 text-sm sm:px-3"
                    aria-label="Sampai tanggal"
                />
                <select
                    v-model="filter.branch"
                    class="min-h-12 w-full min-w-0 rounded-xl border border-line px-2 text-sm sm:px-3"
                    aria-label="Cabang"
                >
                    <option :value="null">Semua cabang</option>
                    <option
                        v-for="branch in branches"
                        :key="branch.id"
                        :value="branch.id"
                    >
                        {{ branch.code }} — {{ branch.name }}
                    </option>
                </select>
                <select
                    v-model="filter.user"
                    class="min-h-12 w-full min-w-0 rounded-xl border border-line px-2 text-sm sm:px-3"
                    aria-label="Kasir"
                >
                    <option :value="null">Semua kasir</option>
                    <option
                        v-for="user in users"
                        :key="user.id"
                        :value="user.id"
                    >
                        {{ user.name }}
                    </option>
                </select>
                <select
                    v-if="view === 'shifts'"
                    v-model="filter.status"
                    class="min-h-12 w-full min-w-0 rounded-xl border border-line px-2 text-sm sm:px-3"
                    aria-label="Status"
                >
                    <option :value="null">Semua status</option>
                    <option value="open">Terbuka</option>
                    <option value="unreconciled">Perlu rekonsiliasi</option>
                    <option value="closed">Ditutup</option>
                </select>
                <button
                    type="submit"
                    :class="{ 'min-[370px]:col-span-2': view === 'daily' }"
                    class="min-h-12 rounded-xl bg-brand px-4 text-sm font-semibold text-white"
                >
                    Terapkan
                </button>
            </form>
            <p v-if="invalidPeriod" role="alert" class="text-sm text-danger">
                Tanggal akhir harus sama dengan atau setelah tanggal awal.
            </p>
            <p v-if="pending" role="status" class="text-sm text-muted">
                Memuat laporan…
            </p>

            <template v-if="view === 'shifts' && shifts">
                <EmptyState
                    v-if="shifts.data.length === 0"
                    title="Belum ada shift"
                    description="Shift yang dibuka kasir akan muncul di sini."
                />
                <ShiftReportTable v-else :rows="shifts.data" />
                <div
                    v-if="shifts.prev_page_url || shifts.next_page_url"
                    class="flex justify-between text-sm"
                >
                    <Link
                        v-if="shifts.prev_page_url"
                        :href="shifts.prev_page_url"
                        class="font-semibold text-brand"
                        >Sebelumnya</Link
                    >
                    <span v-else />
                    <Link
                        v-if="shifts.next_page_url"
                        :href="shifts.next_page_url"
                        class="font-semibold text-brand"
                        >Berikutnya</Link
                    >
                </div>
            </template>

            <section
                v-if="view === 'performance' && performance"
                aria-labelledby="cashier-performance"
                class="rounded-2xl border border-line bg-white"
            >
                <div class="border-b border-line px-5 py-4">
                    <h2 id="cashier-performance" class="font-semibold text-ink">
                        Kinerja kasir per cabang
                    </h2>
                    <p class="mt-1 text-sm text-muted">
                        Periode mengikuti tanggal buka shift dalam WIB.
                        Transaksi lunas dan refund setelah tutup mengikuti shift
                        penerima pembayaran.
                    </p>
                </div>
                <div v-if="performance.length === 0" class="p-5">
                    <EmptyState
                        title="Belum ada shift"
                        description="Coba periode, cabang, atau kasir lain."
                    />
                </div>
                <div
                    v-else
                    tabindex="0"
                    aria-label="Tabel kinerja kasir"
                    class="overflow-x-auto"
                >
                    <table class="w-full min-w-[64rem] text-left text-sm">
                        <thead class="bg-canvas text-xs text-muted">
                            <tr>
                                <th scope="col" class="px-4 py-3">Kasir</th>
                                <th scope="col" class="px-4 py-3">Cabang</th>
                                <th scope="col" class="px-4 py-3">Shift</th>
                                <th scope="col" class="px-4 py-3">
                                    Transaksi dibayar
                                </th>
                                <th scope="col" class="px-4 py-3">
                                    Shift dengan selisih
                                </th>
                                <th scope="col" class="px-4 py-3">Kas lebih</th>
                                <th scope="col" class="px-4 py-3">
                                    Kas kurang
                                </th>
                                <th scope="col" class="px-4 py-3">
                                    Perlu rekonsiliasi
                                </th>
                                <th scope="col" class="px-4 py-3">
                                    Refund setelah tutup
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr
                                v-for="row in performance"
                                :key="`${row.branch_id}-${row.user_id}`"
                            >
                                <th scope="row" class="px-4 py-3 font-medium">
                                    <Link
                                        :href="shiftListLink(row)"
                                        class="text-brand underline"
                                        >{{ row.cashier_name }}</Link
                                    >
                                </th>
                                <td class="px-4 py-3">{{ row.branch_name }}</td>
                                <td class="px-4 py-3">{{ row.shift_count }}</td>
                                <td class="px-4 py-3">
                                    {{ row.paid_transaction_count }}
                                </td>
                                <td class="px-4 py-3">
                                    {{ row.variance_shift_count }}
                                </td>
                                <td class="px-4 py-3">
                                    <Money :value="row.cash_over_total" />
                                </td>
                                <td class="px-4 py-3">
                                    <Money :value="row.cash_short_total" />
                                </td>
                                <td class="px-4 py-3">
                                    {{ row.unreconciled_count }}
                                </td>
                                <td class="px-4 py-3">
                                    <Money
                                        :value="row.post_close_refund_total"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <ShiftReportTable
                v-if="view === 'daily' && daily"
                :rows="daily.rows"
            />
        </div>
    </StaffLayout>
</template>
