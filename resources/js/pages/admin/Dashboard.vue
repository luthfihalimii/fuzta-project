<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DashboardAi from '@/components/admin/DashboardAi.vue';
import SalesOverview, {
    type SalesOverviewProps,
} from '@/components/admin/SalesOverview.vue';
import { formatRupiah } from '@/lib/money';
import StaffIcon from '@/components/StaffIcon.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';

type LowStockRow = {
    ingredient_id: number;
    ingredient_name: string;
    quantity: number;
    low_stock_threshold: number;
    unit: string;
    branch_id: number;
    branch_code: string;
    branch_name: string;
};

const props = defineProps<
    SalesOverviewProps & {
        ai_enabled: boolean;
        today: string;
        pending_approvals: number;
        overview: {
            id: number;
            name: string;
            profit: number | null;
            expired: number;
            expiring: number;
            due: number;
        }[];
        low_stock: LowStockRow[];
        transfers_awaiting_receipt: number;
        shift_attention: {
            overdue: number;
            unreconciled: number;
            unpaid: number;
        };
    }
>();

const query = ref('');
const filters = ['Semua', 'Habis', 'Menipis'] as const;
const filter = ref<(typeof filters)[number]>('Semua');
const rows = computed(() => {
    const term = query.value.trim().toLowerCase();
    return props.low_stock.filter((row) => {
        const status = row.quantity === 0 ? 'Habis' : 'Menipis';
        return (
            (filter.value === 'Semua' || filter.value === status) &&
            [row.ingredient_name, row.branch_name, row.branch_code].some(
                (value) => value.toLowerCase().includes(term),
            )
        );
    });
});
const metrics = computed(() => [
    {
        label: 'Pengajuan perlu persetujuan',
        value: props.pending_approvals,
        href: '/admin/approvals',
    },
    {
        label: 'Bahan habis atau menipis',
        value: props.low_stock.length,
        href: '#stock-title',
    },
    {
        label: 'Transfer menunggu penerimaan',
        value: props.transfers_awaiting_receipt,
        href: '/admin/stock/transfers?status=dispatched#daftar-transfer',
    },
    {
        label: 'Shift lewat jadwal',
        value: props.shift_attention.overdue,
        href: '/admin/shifts?status=open',
    },
    {
        label: 'Kas shift perlu diperiksa',
        value: props.shift_attention.unreconciled,
        href: '/admin/shifts?status=unreconciled',
    },
    {
        label: 'Shift dengan tagihan tertunda',
        value: props.shift_attention.unpaid,
        href: '/admin/shifts?status=open',
    },
]);
</script>

<template>
    <Head title="Dashboard" />
    <StaffLayout>
        <div class="text-forest sm:px-3 xl:px-5">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <h1 class="text-3xl font-medium tracking-tight sm:text-4xl">
                    Dashboard Pemilik
                </h1>
                <a
                    href="#perhatian"
                    class="py-3 font-semibold text-brand underline xl:hidden"
                    >Lihat laba dan peringatan</a
                >
                <div
                    class="flex w-full gap-2 text-sm font-medium sm:w-auto sm:gap-3"
                >
                    <Link
                        class="flex min-h-11 flex-1 items-center justify-center gap-2 border border-line px-2 hover:bg-canvas sm:flex-none sm:px-4"
                        href="/admin/reports/stock"
                        ><StaffIcon
                            class="hidden sm:block"
                            name="stock"
                        />Laporan stok</Link
                    >
                    <Link
                        class="flex min-h-11 flex-1 items-center justify-center gap-2 bg-forest px-2 text-white hover:bg-brand sm:flex-none sm:px-4"
                        :href="
                            branch
                                ? '/admin/reports/sales?branch=' + branch
                                : '/admin/reports/sales'
                        "
                        ><StaffIcon
                            class="hidden sm:block"
                            name="sales"
                        />Laporan penjualan</Link
                    >
                </div>
            </div>
            <SalesOverview
                :branches="branches"
                :branch="branch"
                :trend="trend"
                :top_product="top_product"
            >
                <section
                    id="perhatian"
                    class="scroll-mt-24 border border-line p-4 wrap-anywhere sm:p-5"
                >
                    <h2 class="text-xl font-bold">Perlu perhatian</h2>
                    <p class="mt-1 mb-3 text-muted">Semua cabang</p>
                    <div
                        v-for="b in overview"
                        :key="b.id"
                        class="border-t border-line py-3"
                    >
                        <Link
                            :href="`/admin/finance?branch=${b.id}&from=${today}&to=${today}`"
                            class="block py-1 hover:underline"
                        >
                            <strong>{{ b.name }}</strong>
                            <p class="font-semibold text-brand">
                                {{
                                    b.profit === null
                                        ? 'Biaya hari ini belum lengkap'
                                        : b.profit === 0
                                          ? 'Hari ini impas'
                                          : (b.profit < 0
                                                ? 'Perkiraan rugi hari ini '
                                                : 'Perkiraan laba hari ini ') +
                                            formatRupiah(Math.abs(b.profit))
                                }}
                            </p>
                            <p v-if="b.due" class="font-semibold text-danger">
                                {{ b.due }} tagihan jatuh tempo atau terlambat
                            </p>
                            <span class="underline">Lihat keuangan</span>
                        </Link>
                        <Link
                            v-if="b.expired || b.expiring"
                            :href="'/admin/stock/production?branch=' + b.id"
                            class="block py-2 font-semibold text-danger underline"
                        >
                            <span v-if="b.expired" class="block"
                                >Pisahkan {{ b.expired }} batch
                                kedaluwarsa</span
                            >
                            <span v-if="b.expiring"
                                >{{ b.expiring }} batch mencapai batas pakai
                                dalam 7 hari</span
                            ></Link
                        >
                    </div>
                    <p
                        v-if="
                            !metrics.some((m) => m.value) &&
                            !overview.some(
                                (b) => b.due || b.expired || b.expiring,
                            )
                        "
                        class="py-2"
                    >
                        Tidak ada peringatan saat ini.
                    </p>
                    <component
                        :is="metric.href.startsWith('#') ? 'a' : Link"
                        v-for="metric in metrics.filter((m) => m.value > 0)"
                        :key="metric.label"
                        :href="metric.href"
                        class="flex min-h-14 items-center gap-3 border-t border-line py-2 text-base hover:bg-canvas"
                    >
                        <span
                            class="min-w-8 text-center text-xl font-medium tabular-nums"
                            :class="{ 'bg-lime-accent': metric.value }"
                            >{{ metric.value }}</span
                        >
                        <span class="flex-1">{{ metric.label }}</span>
                        <StaffIcon name="arrow" />
                    </component>
                </section>
            </SalesOverview>
            <DashboardAi v-if="ai_enabled" :branches="branches" />
            <section class="mt-9" aria-labelledby="stock-title">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <h2
                        id="stock-title"
                        class="scroll-mt-24 text-2xl font-medium tracking-tight"
                    >
                        Stok perlu perhatian
                        <span
                            class="ml-2 text-sm font-normal tracking-normal text-muted"
                            >Semua cabang</span
                        >
                    </h2>
                    <label
                        v-if="low_stock.length"
                        class="flex min-h-11 w-full items-center gap-2 border border-line px-3 focus-within:border-forest sm:w-72"
                    >
                        <span class="sr-only">Cari bahan atau cabang</span>
                        <input
                            v-model="query"
                            type="search"
                            placeholder="Cari bahan atau cabang"
                            class="min-w-0 flex-1 text-base placeholder:text-muted sm:text-sm"
                        />
                        <StaffIcon name="search" class="text-muted" />
                    </label>
                </div>
                <p
                    v-if="!low_stock.length"
                    class="mt-5 border-t border-line py-8 text-muted"
                >
                    Semua stok di atas ambang minimum.
                </p>
                <template v-else>
                    <div
                        class="mt-3 flex items-center gap-4 border-b border-line sm:gap-7"
                    >
                        <button
                            v-for="name in filters"
                            :key="name"
                            type="button"
                            :aria-pressed="filter === name"
                            class="min-h-12 cursor-pointer border-b-2 border-transparent text-sm text-muted hover:text-forest aria-pressed:border-forest aria-pressed:font-semibold aria-pressed:text-forest"
                            @click="filter = name"
                        >
                            {{ name }}
                        </button>
                        <span
                            class="ml-auto text-xs text-muted"
                            aria-live="polite"
                            >{{ rows.length }} dari {{ low_stock.length }}</span
                        >
                    </div>
                    <p
                        v-if="!rows.length"
                        role="status"
                        class="py-8 text-muted"
                    >
                        Tidak ada stok yang cocok dengan pencarian dan filter
                        ini.
                    </p>
                    <table
                        v-else
                        class="block w-full text-left text-sm min-[1200px]:table"
                    >
                        <thead
                            class="hidden text-muted min-[1200px]:table-header-group"
                        >
                            <tr class="border-b border-line">
                                <th>Bahan</th>
                                <th>Cabang</th>
                                <th>Stok</th>
                                <th>Minimum</th>
                                <th>Status</th>
                                <th class="text-right">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody class="block min-[1200px]:table-row-group">
                            <tr
                                v-for="row in rows"
                                :key="row.branch_id + '-' + row.ingredient_id"
                                class="grid grid-cols-[1fr_auto] items-center gap-2 border-b border-line py-4 hover:bg-canvas/60 min-[1200px]:table-row"
                            >
                                <td class="col-span-2">
                                    <Link
                                        :href="`/admin/stock/ingredients?branch=${row.branch_id}&ingredient=${row.ingredient_id}`"
                                        class="flex min-h-11 items-center gap-3 font-semibold hover:underline"
                                        :aria-label="
                                            'Lihat stok ' +
                                            row.ingredient_name +
                                            ' ' +
                                            row.branch_code
                                        "
                                    >
                                        <span
                                            class="grid size-9 shrink-0 place-items-center rounded-full"
                                            :class="
                                                row.quantity === 0
                                                    ? 'bg-forest text-white'
                                                    : 'bg-lime-accent'
                                            "
                                            ><StaffIcon name="stock"
                                        /></span>
                                        {{ row.ingredient_name }}
                                    </Link>
                                </td>
                                <td class="text-muted">
                                    {{ row.branch_name
                                    }}<span
                                        class="ml-2 text-xs min-[1200px]:ml-0 min-[1200px]:block"
                                        >{{ row.branch_code }}</span
                                    >
                                </td>
                                <td
                                    class="col-start-1 font-semibold tabular-nums"
                                >
                                    <span class="min-[1200px]:hidden"
                                        >Stok </span
                                    >{{ row.quantity }} {{ row.unit }}
                                </td>
                                <td class="text-muted tabular-nums">
                                    <span class="min-[1200px]:hidden"
                                        >Minimum </span
                                    >{{ row.low_stock_threshold }}
                                    {{ row.unit }}
                                </td>
                                <td
                                    class="col-start-2 row-start-2 text-right min-[1200px]:text-left"
                                >
                                    <span
                                        class="inline-block min-w-20 py-1 text-center text-xs font-medium"
                                        :class="
                                            row.quantity === 0
                                                ? 'bg-red-50 text-danger'
                                                : 'bg-amber-50 text-warning'
                                        "
                                        >{{
                                            row.quantity === 0
                                                ? 'Habis'
                                                : 'Menipis'
                                        }}</span
                                    >
                                </td>
                                <td class="col-span-2">
                                    <div
                                        class="flex flex-wrap items-center gap-x-5 font-medium text-brand min-[1200px]:justify-end"
                                    >
                                        <Link
                                            class="py-3 hover:underline"
                                            :href="`/admin/purchases/create?branch=${row.branch_id}&ingredient=${row.ingredient_id}`"
                                            >Catat penerimaan</Link
                                        >
                                        <Link
                                            class="py-3 hover:underline"
                                            :href="`/admin/stock/transfers?destination=${row.branch_id}&ingredient=${row.ingredient_id}`"
                                            >Transfer masuk</Link
                                        >
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </template>
            </section>
        </div>
    </StaffLayout>
</template>
<style scoped>
th {
    padding-block: 1rem;
    font-weight: 400;
}
@media (min-width: 1200px) {
    :is(th, td):first-child {
        padding-left: 0.75rem;
    }
    :is(th, td):last-child {
        padding-right: 0.75rem;
    }
    td {
        padding-block: 0.75rem;
    }
    :is(td, th):not(:last-child) {
        padding-right: 0.75rem;
    }
}
</style>
