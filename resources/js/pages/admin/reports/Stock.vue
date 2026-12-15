<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import Badge from '@/components/Badge.vue';
import Button from '@/components/Button.vue';
import EmptyState from '@/components/EmptyState.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import { formatDateTime } from '@/lib/datetime';

type BranchOption = {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
};

type BalanceRow = {
    branch_id: number;
    branch_code: string;
    branch_name: string;
    ingredient_id: number;
    ingredient_name: string;
    quantity: number;
    low_stock_threshold: number;
    unit: string;
    is_low_stock: boolean;
};

type MovementRow = {
    id: number;
    branch_id: number;
    branch_code: string | null;
    branch_name: string | null;
    ingredient_name: string | null;
    unit: string | null;
    quantity: number;
    type: string;
    type_label: string;
    reason: string;
    actor_name: string | null;
    created_at: string | null;
};

type ActivitySummary = {
    branch_id: number;
    branch_code: string;
    ingredient_id: number;
    ingredient_name: string;
    unit: string;
    waste: number;
    overage: number;
    shortage: number;
};

type ActivityDetail = {
    event_id: number;
    branch_code: string;
    ingredient_name: string;
    unit: string;
    kind: 'waste' | 'opname';
    quantity: number;
    created_at: string;
    note: string | null;
    reference: string;
    counted_quantity: number | null;
    system_quantity: number | null;
    movement_id: number | null;
};

const props = defineProps<{
    filters: {
        from: string;
        to: string;
        branch: number | null;
        ingredient: number | null;
    };
    branches: BranchOption[];
    ingredients: { id: number; name: string }[];
    balances: BalanceRow[];
    low_stock: BalanceRow[];
    movements: MovementRow[];
    summary: ActivitySummary[];
    details: {
        data: ActivityDetail[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();

const form = useForm({
    from: props.filters.from,
    to: props.filters.to,
    branch: props.filters.branch ?? '',
    ingredient: props.filters.ingredient ?? '',
});
const movementType = ref('');

const typeOptions = [
    { value: 'opening', label: 'Stok awal' },
    { value: 'receipt', label: 'Penerimaan' },
    { value: 'waste', label: 'Rusak' },
    { value: 'adjustment', label: 'Koreksi' },
    { value: 'count_correction', label: 'Koreksi opname' },
];

const filteredMovements = computed(() =>
    props.movements.filter(
        (movement) =>
            !movementType.value || movement.type === movementType.value,
    ),
);

function reportQuery(
    branch = props.filters.branch,
    ingredient = props.filters.ingredient,
): URLSearchParams {
    const query = new URLSearchParams({
        from: props.filters.from,
        to: props.filters.to,
    });
    if (branch !== null) query.set('branch', String(branch));
    if (ingredient !== null) query.set('ingredient', String(ingredient));
    return query;
}

function applyFilters(): void {
    form.get('/admin/reports/stock', { preserveScroll: true, replace: true });
}

async function focusDetails(): Promise<void> {
    await nextTick();
    document.getElementById('details-heading')?.focus();
}

function typeTone(
    type: string,
): 'info' | 'success' | 'danger' | 'warning' | 'neutral' {
    return {
        opening: 'info',
        receipt: 'success',
        waste: 'danger',
        adjustment: 'warning',
        count_correction: 'neutral',
    }[type] as 'info' | 'success' | 'danger' | 'warning' | 'neutral';
}

function signed(value: number): string {
    return value > 0 ? `+${value}` : String(value);
}
</script>

<template>
    <Head title="Laporan Stok" />

    <StaffLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-ink">Laporan stok</h1>
                    <p class="mt-1 text-sm text-muted">
                        Saldo fisik saat ini dan riwayat stok per periode.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link
                        href="/admin/reports/sales"
                        class="inline-flex min-h-12 items-center rounded-xl border border-line bg-white px-4 text-sm font-semibold text-ink transition hover:bg-canvas"
                    >
                        Laporan penjualan
                    </Link>
                    <Link
                        href="/admin/audit"
                        class="inline-flex min-h-12 items-center rounded-xl border border-line bg-white px-4 text-sm font-semibold text-ink transition hover:bg-canvas"
                    >
                        Audit
                    </Link>
                </div>
            </div>

            <form
                class="flex flex-wrap items-end gap-3 rounded-2xl border border-line bg-white p-5"
                @submit.prevent="applyFilters"
            >
                <label class="block min-w-44 flex-1">
                    <span class="mb-1.5 block text-sm font-medium text-ink">
                        Cabang
                    </span>
                    <select
                        v-model="form.branch"
                        class="min-h-12 w-full rounded-xl border border-line bg-white px-3.5 text-base text-ink transition outline-none focus:border-brand focus:ring-2 focus:ring-brand/20"
                    >
                        <option value="">Semua cabang</option>
                        <option
                            v-for="option in props.branches"
                            :key="option.id"
                            :value="option.id"
                        >
                            {{ option.code }} ({{ option.name }})
                            {{ option.is_active ? '' : ' · Nonaktif' }}
                        </option>
                    </select>
                </label>

                <label class="block min-w-44 flex-1">
                    <span class="mb-1.5 block text-sm font-medium text-ink"
                        >Bahan</span
                    >
                    <select
                        v-model="form.ingredient"
                        class="min-h-12 w-full rounded-xl border border-line bg-white px-3 text-ink"
                    >
                        <option value="">Semua bahan</option>
                        <option
                            v-for="ingredient in props.ingredients"
                            :key="ingredient.id"
                            :value="ingredient.id"
                        >
                            {{ ingredient.name }}
                        </option>
                    </select>
                </label>
                <label class="block min-w-36 flex-1">
                    <span class="mb-1.5 block text-sm font-medium text-ink"
                        >Dari tanggal (WIB)</span
                    >
                    <input
                        v-model="form.from"
                        type="date"
                        required
                        class="min-h-12 w-full rounded-xl border border-line bg-white px-3 text-ink"
                    />
                </label>
                <label class="block min-w-36 flex-1">
                    <span class="mb-1.5 block text-sm font-medium text-ink"
                        >Sampai tanggal (WIB)</span
                    >
                    <input
                        v-model="form.to"
                        type="date"
                        required
                        class="min-h-12 w-full rounded-xl border border-line bg-white px-3 text-ink"
                    />
                </label>
                <Button type="submit" :disabled="form.processing">{{
                    form.processing ? 'Memuat…' : 'Terapkan'
                }}</Button>
                <a
                    :href="`/admin/reports/stock.csv?${reportQuery()}`"
                    class="inline-flex min-h-12 items-center rounded-xl border border-line bg-white px-4 text-sm font-semibold text-ink transition hover:bg-canvas"
                >
                    Unduh CSV
                </a>
                <p
                    v-if="Object.keys(form.errors).length"
                    class="w-full text-sm text-danger"
                    role="alert"
                >
                    {{ Object.values(form.errors)[0] }}
                </p>
            </form>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="rounded-2xl border border-line bg-white p-5">
                    <p class="text-sm text-muted">Baris saldo bahan</p>
                    <p class="mt-2 text-2xl font-bold text-ink tabular-nums">
                        {{ props.balances.length }}
                    </p>
                </div>
                <div class="rounded-2xl border border-line bg-white p-5">
                    <p class="text-sm text-muted">Bahan menipis</p>
                    <p
                        class="mt-2 text-2xl font-bold tabular-nums"
                        :class="
                            props.low_stock.length > 0
                                ? 'text-warning'
                                : 'text-success'
                        "
                    >
                        {{ props.low_stock.length }}
                    </p>
                </div>
            </div>

            <section class="rounded-2xl border border-line bg-white">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-4"
                >
                    <h2 class="font-semibold text-ink">Stok menipis</h2>
                    <p class="text-sm text-muted">
                        Bahan dengan ambang 0 muncul saat stok habis. Email
                        alert memakai ambang di atas 0.
                    </p>
                    <Badge
                        :tone="
                            props.low_stock.length > 0 ? 'warning' : 'success'
                        "
                    >
                        {{ props.low_stock.length }} bahan
                    </Badge>
                </div>

                <div
                    v-if="props.low_stock.length === 0"
                    class="px-5 py-8 text-center text-sm text-muted"
                >
                    Tidak ada stok menipis pada pilihan cabang dan bahan ini.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full min-w-[680px] text-left text-sm">
                        <thead
                            class="bg-canvas text-xs tracking-wide text-muted uppercase"
                        >
                            <tr>
                                <th class="px-5 py-3">Cabang</th>
                                <th class="px-5 py-3">Bahan</th>
                                <th class="px-5 py-3 text-right">Stok</th>
                                <th class="px-5 py-3 text-right">Minimum</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr
                                v-for="row in props.low_stock"
                                :key="`${row.branch_id}-${row.ingredient_id}`"
                            >
                                <td class="px-5 py-4 text-muted">
                                    {{ row.branch_code }} —
                                    {{ row.branch_name }}
                                </td>
                                <td class="px-5 py-4 font-medium text-ink">
                                    {{ row.ingredient_name }}
                                </td>
                                <td
                                    class="px-5 py-4 text-right font-semibold text-warning tabular-nums"
                                >
                                    {{ row.quantity }} {{ row.unit }}
                                </td>
                                <td
                                    class="px-5 py-4 text-right text-muted tabular-nums"
                                >
                                    {{ row.low_stock_threshold }} {{ row.unit }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section
                class="rounded-2xl border border-line bg-white"
                aria-labelledby="summary-heading"
            >
                <div class="border-b border-line px-5 py-4">
                    <h2 id="summary-heading" class="font-semibold text-ink">
                        Bahan terbuang dan selisih opname
                    </h2>
                    <p class="mt-1 text-sm text-muted">
                        {{ props.filters.from }} sampai
                        {{ props.filters.to }} (WIB)
                    </p>
                </div>
                <p
                    v-if="!props.summary.length"
                    class="px-5 py-8 text-sm text-muted"
                >
                    Tidak ada bahan terbuang atau selisih opname pada periode
                    ini.
                </p>
                <div v-else class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left text-sm">
                        <thead
                            class="bg-canvas text-xs tracking-wide text-muted uppercase"
                        >
                            <tr>
                                <th scope="col" class="px-5 py-3">Cabang</th>
                                <th scope="col" class="px-5 py-3">Bahan</th>
                                <th scope="col" class="px-5 py-3 text-right">
                                    Terbuang
                                </th>
                                <th scope="col" class="px-5 py-3 text-right">
                                    Selisih kurang
                                </th>
                                <th scope="col" class="px-5 py-3 text-right">
                                    Selisih lebih
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line tabular-nums">
                            <tr
                                v-for="row in props.summary"
                                :key="`${row.branch_id}-${row.ingredient_id}-${row.unit}`"
                            >
                                <td class="px-5 py-3 text-muted">
                                    {{ row.branch_code }}
                                </td>
                                <td class="px-5 py-3">
                                    <Link
                                        :href="`/admin/reports/stock?${reportQuery(row.branch_id, row.ingredient_id)}#detail-waste-opname`"
                                        class="font-semibold text-brand underline underline-offset-2"
                                        :aria-label="`Lihat rincian ${row.ingredient_name} di ${row.branch_code}`"
                                        @success="focusDetails"
                                    >
                                        {{ row.ingredient_name }}
                                    </Link>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    {{ row.waste }} {{ row.unit }}
                                </td>
                                <td class="px-5 py-3 text-right">
                                    {{ row.shortage }} {{ row.unit }}
                                </td>
                                <td class="px-5 py-3 text-right">
                                    {{ row.overage }} {{ row.unit }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section
                id="detail-waste-opname"
                class="scroll-mt-16 rounded-2xl border border-line bg-white"
                aria-labelledby="details-heading"
            >
                <h2
                    id="details-heading"
                    tabindex="-1"
                    class="border-b border-line px-5 py-4 font-semibold text-ink"
                >
                    Rincian bahan terbuang dan selisih opname
                </h2>
                <p
                    v-if="!props.details.data.length"
                    class="px-5 py-8 text-sm text-muted"
                >
                    Tidak ada rincian pada periode ini.
                </p>
                <div v-else class="overflow-x-auto">
                    <table class="w-full min-w-[760px] text-left text-sm">
                        <thead
                            class="bg-canvas text-xs tracking-wide text-muted uppercase"
                        >
                            <tr>
                                <th scope="col" class="px-5 py-3">
                                    Waktu (WIB)
                                </th>
                                <th scope="col" class="px-5 py-3">Cabang</th>
                                <th scope="col" class="px-5 py-3">Bahan</th>
                                <th scope="col" class="px-5 py-3">Referensi</th>
                                <th scope="col" class="px-5 py-3 text-right">
                                    Jumlah
                                </th>
                                <th scope="col" class="px-5 py-3">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr
                                v-for="row in props.details.data"
                                :key="`${row.kind}-${row.event_id}`"
                            >
                                <td
                                    class="px-5 py-3 whitespace-nowrap text-muted"
                                >
                                    {{ formatDateTime(row.created_at) }}
                                </td>
                                <td class="px-5 py-3">{{ row.branch_code }}</td>
                                <td class="px-5 py-3 font-medium">
                                    {{ row.ingredient_name }}
                                </td>
                                <td class="px-5 py-3">
                                    {{ row.reference }}
                                    <p
                                        v-if="
                                            row.kind === 'opname' &&
                                            row.movement_id
                                        "
                                        class="text-xs text-muted"
                                    >
                                        Koreksi mutasi #{{ row.movement_id }}
                                    </p>
                                </td>
                                <td
                                    class="px-5 py-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{
                                        row.kind === 'opname'
                                            ? signed(row.quantity)
                                            : row.quantity
                                    }}
                                    {{ row.unit }}
                                    <p
                                        v-if="row.kind === 'opname'"
                                        class="text-xs text-muted"
                                    >
                                        Hitung {{ row.counted_quantity }} dari
                                        saldo {{ row.system_quantity }}
                                    </p>
                                </td>
                                <td class="px-5 py-3 text-muted">
                                    {{ row.note }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <nav
                    v-if="
                        props.details.prev_page_url ||
                        props.details.next_page_url
                    "
                    class="flex justify-between gap-4 border-t border-line px-5 py-4 text-sm"
                    aria-label="Halaman rincian stok"
                >
                    <Link
                        v-if="props.details.prev_page_url"
                        :href="props.details.prev_page_url"
                        class="font-semibold text-brand"
                        @success="focusDetails"
                        >Sebelumnya</Link
                    >
                    <Link
                        v-if="props.details.next_page_url"
                        :href="props.details.next_page_url"
                        class="ml-auto font-semibold text-brand"
                        @success="focusDetails"
                        >Berikutnya</Link
                    >
                </nav>
            </section>

            <section class="rounded-2xl border border-line bg-white">
                <div class="border-b border-line px-5 py-4">
                    <h2 class="font-semibold text-ink">Saldo bahan</h2>
                </div>

                <div v-if="props.balances.length === 0" class="p-5">
                    <EmptyState
                        title="Belum ada bahan"
                        description="Tambahkan bahan dan stok awal terlebih dahulu."
                    />
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full min-w-[760px] text-left text-sm">
                        <thead
                            class="bg-canvas text-xs tracking-wide text-muted uppercase"
                        >
                            <tr>
                                <th class="px-5 py-3">Cabang</th>
                                <th class="px-5 py-3">Bahan</th>
                                <th class="px-5 py-3 text-right">Stok</th>
                                <th class="px-5 py-3 text-right">Minimum</th>
                                <th class="px-5 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr
                                v-for="row in props.balances"
                                :key="`${row.branch_id}-${row.ingredient_id}`"
                            >
                                <td class="px-5 py-4 text-muted">
                                    {{ row.branch_code }} —
                                    {{ row.branch_name }}
                                </td>
                                <td class="px-5 py-4 font-medium text-ink">
                                    {{ row.ingredient_name }}
                                </td>
                                <td
                                    class="px-5 py-4 text-right font-semibold text-ink tabular-nums"
                                >
                                    {{ row.quantity }} {{ row.unit }}
                                </td>
                                <td
                                    class="px-5 py-4 text-right text-muted tabular-nums"
                                >
                                    {{ row.low_stock_threshold }} {{ row.unit }}
                                </td>
                                <td class="px-5 py-4">
                                    <Badge
                                        :tone="
                                            row.is_low_stock
                                                ? 'warning'
                                                : 'success'
                                        "
                                    >
                                        {{
                                            row.is_low_stock
                                                ? 'Menipis'
                                                : 'Aman'
                                        }}
                                    </Badge>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-2xl border border-line bg-white">
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4"
                >
                    <div>
                        <h2 class="font-semibold text-ink">Pergerakan stok</h2>
                        <p class="mt-1 text-sm text-muted">
                            Maksimal 200 pergerakan terbaru pada periode
                            terpilih.
                        </p>
                    </div>
                    <Badge tone="info">
                        {{ filteredMovements.length }} baris
                    </Badge>
                </div>

                <div
                    class="grid gap-3 border-b border-line bg-canvas/60 px-5 py-4 sm:grid-cols-4"
                >
                    <label class="block sm:col-span-2">
                        <span class="mb-1.5 block text-sm font-medium text-ink">
                            Jenis
                        </span>
                        <select
                            v-model="movementType"
                            class="min-h-12 w-full rounded-xl border border-line bg-white px-3 text-sm text-ink outline-none focus:border-brand focus:ring-2 focus:ring-brand/20"
                        >
                            <option value="">Semua jenis</option>
                            <option
                                v-for="option in typeOptions"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </label>
                </div>

                <div v-if="filteredMovements.length === 0" class="p-5">
                    <EmptyState
                        title="Belum ada pergerakan"
                        description="Tidak ada pergerakan stok pada filter ini."
                    />
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full min-w-[900px] text-left text-sm">
                        <thead
                            class="bg-canvas text-xs tracking-wide text-muted uppercase"
                        >
                            <tr>
                                <th class="px-5 py-3">Waktu</th>
                                <th class="px-5 py-3">Cabang</th>
                                <th class="px-5 py-3">Bahan</th>
                                <th class="px-5 py-3">Jenis</th>
                                <th class="px-5 py-3 text-right">Jumlah</th>
                                <th class="px-5 py-3">Alasan</th>
                                <th class="px-5 py-3">Oleh</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr
                                v-for="movement in filteredMovements"
                                :key="movement.id"
                            >
                                <td
                                    class="px-5 py-4 whitespace-nowrap text-muted"
                                >
                                    {{ formatDateTime(movement.created_at) }}
                                </td>
                                <td class="px-5 py-4 text-muted">
                                    {{ movement.branch_code ?? '—' }}
                                </td>
                                <td class="px-5 py-4 font-medium text-ink">
                                    {{ movement.ingredient_name ?? '—' }}
                                </td>
                                <td class="px-5 py-4">
                                    <Badge :tone="typeTone(movement.type)">
                                        {{ movement.type_label }}
                                    </Badge>
                                </td>
                                <td
                                    class="px-5 py-4 text-right font-semibold tabular-nums"
                                    :class="
                                        movement.quantity < 0
                                            ? 'text-danger'
                                            : 'text-success'
                                    "
                                >
                                    {{ signed(movement.quantity) }}
                                    <span
                                        class="text-xs font-normal text-muted"
                                    >
                                        {{ movement.unit }}
                                    </span>
                                </td>
                                <td class="px-5 py-4 text-muted">
                                    {{ movement.reason }}
                                </td>
                                <td class="px-5 py-4 text-muted">
                                    {{ movement.actor_name ?? '—' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </StaffLayout>
</template>
