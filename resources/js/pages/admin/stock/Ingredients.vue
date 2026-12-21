<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Badge from '@/components/Badge.vue';
import Button from '@/components/Button.vue';
import EmptyState from '@/components/EmptyState.vue';
import Input from '@/components/Input.vue';
import Select from '@/components/Select.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';

type UnitRow = {
    id: number;
    code: string;
    name: string;
};

type BranchRow = {
    id: number;
    name: string;
    code: string;
    is_active: boolean;
};

type IngredientRow = {
    id: number;
    name: string;
    unit: { code: string | null };
    low_stock_threshold: number;
    balances: { branch_id: number; quantity: number }[];
};

const props = defineProps<{
    units: UnitRow[];
    branches: BranchRow[];
    ingredients: IngredientRow[];
}>();

const page = usePage();
const query = new URLSearchParams(page.url.split('?')[1]);
const queryBranch = props.branches.find(
    (branch) => branch.id === Number(query.get('branch')),
);
const queryIngredient = props.ingredients.find(
    (ingredient) => ingredient.id === Number(query.get('ingredient')),
);
const branchId = ref(
    queryBranch?.id ??
        props.branches.find((branch) => branch.is_active)?.id ??
        props.branches[0]?.id ??
        null,
);
const search = ref(queryIngredient?.name ?? '');
const filters = ['Semua', 'Menipis', 'Habis'] as const;
const filter = ref<(typeof filters)[number]>('Semua');
const showOpening = ref(false);
const branchOptions = props.branches.map((branch) => ({
    value: branch.id,
    label: `${branch.name}${branch.is_active ? '' : ' (nonaktif)'}`,
}));
const visibleIngredients = computed(() =>
    props.ingredients
        .map((ingredient) => ({
            ...ingredient,
            quantity:
                ingredient.balances.find(
                    (balance) => balance.branch_id === branchId.value,
                )?.quantity ?? 0,
        }))
        .filter(
            (ingredient) =>
                ingredient.name
                    .toLowerCase()
                    .includes(search.value.trim().toLowerCase()) &&
                (filter.value === 'Semua' ||
                    (filter.value === 'Habis'
                        ? ingredient.quantity === 0
                        : ingredient.quantity > 0 &&
                          ingredient.quantity <=
                              ingredient.low_stock_threshold)),
        ),
);
const branchIsActive = computed(() =>
    props.branches.some(
        (branch) => branch.id === branchId.value && branch.is_active,
    ),
);

const form = useForm({
    name: '',
    base_unit_id: null as number | null,
    low_stock_threshold: 0,
    opening_quantity: '' as string | number,
    opening_branch_id: branchId.value,
    opening_reason: '',
});

const unitOptions = props.units.map((unit) => ({
    value: unit.id,
    label: `${unit.code} — ${unit.name}`,
}));

function submit(): void {
    form.transform((fields) => ({
        ...fields,
        opening_quantity: showOpening.value ? fields.opening_quantity : null,
        opening_branch_id: showOpening.value ? fields.opening_branch_id : null,
        opening_reason: showOpening.value ? fields.opening_reason : null,
    })).post('/admin/stock/ingredients', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            showOpening.value = false;
        },
    });
}
</script>

<template>
    <Head title="Stok bahan" />

    <StaffLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-ink">Stok bahan</h1>
                    <p class="mt-1 text-sm text-muted">
                        Kelola bahan, satuan dasar, dan ambang stok menipis.
                    </p>
                </div>
                <nav
                    class="flex flex-wrap gap-3 text-sm font-semibold text-brand"
                    aria-label="Pekerjaan stok"
                >
                    <Link href="/admin/purchases/create">Terima barang</Link>
                    <Link
                        :href="
                            branchId
                                ? '/admin/stock/production?branch=' + branchId
                                : '/admin/stock/production'
                        "
                        >Batch dan produksi</Link
                    >
                    <Link href="/admin/stock/transfers">Transfer</Link>
                    <Link
                        :href="
                            branchId
                                ? `/admin/stock/counts?branch=${branchId}`
                                : '/admin/stock/counts'
                        "
                        >Opname</Link
                    >
                    <Link
                        :href="
                            branchId
                                ? `/admin/stock/movements?branch=${branchId}`
                                : '/admin/stock/movements'
                        "
                        >Riwayat</Link
                    >
                </nav>
            </div>

            <div
                v-if="page.props.flash.success"
                class="rounded-xl border border-success/20 bg-success/10 px-4 py-3 text-sm text-success"
            >
                {{ page.props.flash.success }}
            </div>
            <div
                v-if="page.props.flash.error"
                class="rounded-xl border border-danger/20 bg-danger/10 px-4 py-3 text-sm text-danger"
            >
                {{ page.props.flash.error }}
            </div>

            <details class="rounded-2xl border border-line bg-white px-5">
                <summary
                    class="cursor-pointer py-3 text-sm font-semibold text-ink"
                >
                    Pengaturan dan laporan persediaan
                </summary>
                <nav
                    class="flex flex-wrap gap-4 pb-4 text-sm font-semibold text-brand"
                    aria-label="Pengaturan persediaan"
                >
                    <Link href="/admin/stock/units">Satuan &amp; konversi</Link>
                    <Link href="/admin/stock/recipes">Resep</Link>
                    <Link href="/admin/purchases">Pembelian</Link>
                    <Link href="/admin/suppliers">Pemasok</Link>
                    <Link href="/admin/reports/stock">Laporan stok</Link>
                </nav>
            </details>

            <section class="rounded-2xl border border-line bg-white p-5">
                <h2 class="font-semibold text-ink">Tambah bahan</h2>

                <div
                    v-if="props.units.length === 0"
                    class="mt-4 rounded-xl border border-warning/20 bg-warning/10 px-4 py-3 text-sm text-warning"
                >
                    Satuan belum tersedia. Jalankan seeder satuan terlebih
                    dahulu.
                </div>

                <form
                    class="mt-4 grid gap-4 sm:grid-cols-3"
                    @submit.prevent="submit"
                >
                    <Input
                        v-model="form.name"
                        label="Nama bahan"
                        :error="form.errors.name"
                        required
                    />
                    <Select
                        v-model="form.base_unit_id"
                        label="Satuan dasar"
                        :options="unitOptions"
                        placeholder="Pilih satuan"
                        :error="form.errors.base_unit_id"
                        required
                    />
                    <Input
                        v-model="form.low_stock_threshold"
                        type="number"
                        min="0"
                        inputmode="numeric"
                        label="Ambang stok menipis"
                        :error="form.errors.low_stock_threshold"
                        required
                    />

                    <div v-if="branches.length > 0" class="sm:col-span-3">
                        <label
                            class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold"
                        >
                            <input
                                v-model="showOpening"
                                type="checkbox"
                                @change="form.opening_branch_id = branchId"
                            />
                            Ajukan stok awal
                        </label>
                        <div
                            v-if="showOpening"
                            class="grid gap-4 sm:grid-cols-3"
                        >
                            <Select
                                v-model="form.opening_branch_id"
                                label="Cabang stok awal"
                                :options="branchOptions"
                                :error="form.errors.opening_branch_id"
                                required
                            />
                            <Input
                                v-model="form.opening_quantity"
                                type="number"
                                min="1"
                                inputmode="numeric"
                                label="Jumlah stok awal"
                                :error="form.errors.opening_quantity"
                                required
                            />
                            <Input
                                v-model="form.opening_reason"
                                label="Alasan stok awal"
                                :error="form.errors.opening_reason"
                                maxlength="1000"
                                required
                            />
                        </div>
                    </div>
                    <div class="sm:col-span-3">
                        <Button
                            type="submit"
                            :disabled="
                                form.processing || props.units.length === 0
                            "
                        >
                            {{
                                form.processing
                                    ? 'Menyimpan...'
                                    : 'Tambah bahan'
                            }}
                        </Button>
                    </div>
                </form>
            </section>

            <section class="rounded-2xl border border-line bg-white">
                <div class="space-y-3 border-b border-line p-5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <Select
                            v-model="branchId"
                            label="Cabang"
                            :options="branchOptions"
                        />
                        <Input
                            v-model="search"
                            type="search"
                            label="Cari bahan"
                        />
                    </div>
                    <div
                        class="flex flex-wrap gap-2"
                        role="group"
                        aria-label="Filter stok"
                    >
                        <button
                            v-for="option in filters"
                            :key="option"
                            type="button"
                            class="min-h-11 rounded-xl border border-line px-3 text-sm font-semibold"
                            :class="
                                filter === option
                                    ? 'bg-brand text-white'
                                    : 'hover:bg-canvas'
                            "
                            :aria-pressed="filter === option"
                            @click="filter = option"
                        >
                            {{ option }}
                        </button>
                    </div>
                </div>
                <div
                    v-if="!branchId || visibleIngredients.length === 0"
                    class="p-5"
                >
                    <EmptyState
                        :title="
                            !branchId
                                ? 'Belum ada cabang'
                                : 'Tidak ada bahan yang cocok'
                        "
                    />
                </div>
                <ul v-else class="divide-y divide-line">
                    <li
                        v-for="ingredient in visibleIngredients"
                        :key="ingredient.id"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-4"
                    >
                        <div>
                            <p class="font-semibold text-ink">
                                {{ ingredient.name }}
                            </p>
                            <p class="mt-1 text-sm text-muted">
                                <strong class="text-ink"
                                    >{{ ingredient.quantity }}
                                    {{ ingredient.unit.code }}</strong
                                >
                                · Minimum {{ ingredient.low_stock_threshold }}
                            </p>
                        </div>
                        <div
                            class="flex flex-wrap items-center gap-3 text-sm font-semibold"
                        >
                            <Badge
                                v-if="ingredient.quantity === 0"
                                tone="danger"
                                >Habis</Badge
                            >
                            <Badge
                                v-else-if="
                                    ingredient.quantity <=
                                    ingredient.low_stock_threshold
                                "
                                tone="warning"
                                >Menipis</Badge
                            >
                            <Link
                                v-if="branchIsActive"
                                class="text-brand underline underline-offset-2"
                                :href="`/admin/purchases/create?branch=${branchId}&ingredient=${ingredient.id}`"
                                >Terima stok</Link
                            >
                            <Link
                                v-if="branchIsActive && branches.length > 1"
                                class="text-brand underline underline-offset-2"
                                :href="`/admin/stock/transfers?origin=${branchId}&ingredient=${ingredient.id}`"
                                >Transfer</Link
                            >
                            <Link
                                v-if="branchIsActive"
                                class="text-brand underline underline-offset-2"
                                :href="`/admin/stock/movements?branch=${branchId}&ingredient=${ingredient.id}#riwayat`"
                                >Riwayat</Link
                            >
                        </div>
                    </li>
                </ul>
            </section>
        </div>
    </StaffLayout>
</template>
