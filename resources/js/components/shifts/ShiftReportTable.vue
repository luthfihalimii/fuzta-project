<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ShiftStatusBadge from '@/components/shifts/ShiftStatusBadge.vue';
import { formatDateTime } from '@/lib/datetime';
import { formatRupiah } from '@/lib/money';
import type { ShiftSummaryData } from '@/lib/shift';

type Staff = {
    branch_code: string | null;
    branch_name: string | null;
    cashier_name: string | null;
};
export type ShiftRow = Staff & ShiftSummaryData;
export type DailyRow = Staff & {
    date: string;
    branch_id: number;
    user_id: number;
    closed_shift_count: number;
    open_count: number;
    unreconciled_count: number;
    cash_sales_total: number;
    qris_sales_total: number;
    cash_in_total: number;
    cash_out_total: number;
    expected_cash: number;
    counted_cash: number;
    variance: number;
    cash_deposited: number;
};

defineProps<{ rows: ShiftRow[] | DailyRow[] }>();

function amount(value: number | null) {
    return value === null ? 'Belum tersedia' : formatRupiah(value);
}
</script>

<template>
    <div class="@container text-sm">
        <div
            class="hidden grid-cols-[1fr_1.15fr_1fr_1.2fr] gap-8 border-y border-line bg-canvas px-5 py-3 font-medium text-muted @[62rem]:grid"
        >
            <span>Cabang dan kasir</span>
            <span>Shift</span>
            <span>Transaksi</span>
            <span>Rekap kas</span>
        </div>
        <article
            v-for="row in rows"
            :key="
                'id' in row
                    ? row.id
                    : [row.date, row.branch_id, row.user_id].join('-')
            "
            class="grid items-start gap-4 border-b border-line py-5 first-of-type:max-[68rem]:border-t @xl:grid-cols-2 @xl:gap-x-8 @xl:px-5 @[62rem]:grid-cols-[1fr_1.15fr_1fr_1.2fr]"
        >
            <div
                class="grid min-w-0 grid-cols-[1fr_auto] items-center gap-x-2 wrap-break-word @xl:block"
            >
                <h2 class="font-semibold">
                    {{ row.branch_code }} · {{ row.branch_name }}
                </h2>
                <p class="mt-1 text-muted">
                    {{ row.cashier_name ?? 'Kasir tidak tercatat' }}
                </p>
                <Link
                    v-if="'id' in row"
                    :href="'/admin/shifts/' + row.id"
                    class="col-start-2 row-span-2 row-start-1 mt-1 inline-flex min-h-11 items-center font-semibold text-brand underline underline-offset-4 hover:text-forest"
                    >Detail</Link
                >
            </div>
            <div v-if="'id' in row" class="space-y-1">
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <span class="font-medium">{{
                        row.window_key === 'morning'
                            ? 'Pagi'
                            : row.window_key === 'evening'
                              ? 'Sore'
                              : row.window_key
                    }}</span>
                    <ShiftStatusBadge :shift="row" />
                </div>
                <p>
                    <span class="text-muted">Buka</span>
                    {{ formatDateTime(row.opened_at) }}
                </p>
                <p v-if="row.closed_at">
                    <span class="text-muted">Tutup</span>
                    {{ formatDateTime(row.closed_at) }}
                </p>
            </div>
            <div v-else class="space-y-1">
                <p class="font-medium">{{ row.date }}</p>
                <p>
                    {{ row.open_count }} terbuka ·
                    {{ row.closed_shift_count }} ditutup
                </p>
                <p
                    :class="
                        row.unreconciled_count ? 'text-warning' : 'text-muted'
                    "
                >
                    {{ row.unreconciled_count }} perlu rekonsiliasi
                </p>
            </div>
            <dl>
                <div v-if="'opening_cash' in row">
                    <dt>Kas awal</dt>
                    <dd>{{ amount(row.opening_cash) }}</dd>
                </div>
                <div>
                    <dt>Tunai</dt>
                    <dd>{{ amount(row.cash_sales_total) }}</dd>
                </div>
                <div>
                    <dt>QRIS</dt>
                    <dd>{{ amount(row.qris_sales_total) }}</dd>
                </div>
                <template v-if="'date' in row">
                    <div>
                        <dt>Kas masuk</dt>
                        <dd>{{ amount(row.cash_in_total) }}</dd>
                    </div>
                    <div>
                        <dt>Kas keluar</dt>
                        <dd>{{ amount(row.cash_out_total) }}</dd>
                    </div>
                </template>
            </dl>
            <dl>
                <div>
                    <dt>Seharusnya</dt>
                    <dd>{{ amount(row.expected_cash) }}</dd>
                </div>
                <div>
                    <dt>Dihitung</dt>
                    <dd>{{ amount(row.counted_cash) }}</dd>
                </div>
                <div>
                    <dt>Selisih</dt>
                    <dd :class="{ 'text-danger': row.variance }">
                        {{ amount(row.variance) }}
                    </dd>
                </div>
                <div>
                    <dt>Setoran</dt>
                    <dd>{{ amount(row.cash_deposited) }}</dd>
                </div>
            </dl>
        </article>
        <p v-if="!rows.length" class="py-8 text-center text-muted">
            Belum ada data.
        </p>
    </div>
</template>
<style scoped>
dl > div {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    column-gap: 0.5rem;
    line-height: 1.625rem;
}
dt {
    color: var(--color-muted);
}
dd {
    margin-left: auto;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
    font-weight: 500;
}
</style>
