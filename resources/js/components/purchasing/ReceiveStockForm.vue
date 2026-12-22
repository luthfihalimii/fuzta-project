<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Button from '@/components/Button.vue';
import Input from '@/components/Input.vue';
import Select from '@/components/Select.vue';
import { formatRupiah } from '@/lib/money';
import type { BranchOption, BranchSummary } from '@/lib/order';

type SupplierOption = {
    id: number;
    name: string;
};

type UnitOption = {
    id: number;
    code: string;
    name: string;
};

type IngredientOption = {
    id: number;
    name: string;
    base_unit_id: number;
    unit: string | null;
};

type FormRow = {
    ingredient_id: number | null;
    unit_id: number | null;
    quantity: string | number;
    unit_price: string | number;
    batch_code: string;
    expires_on: string;
};

const props = defineProps<{
    branch: BranchSummary | null;
    branches: BranchOption[];
    canChooseBranch: boolean;
    suppliers: SupplierOption[];
    units: UnitOption[];
    ingredients: IngredientOption[];
    defaultDate: string;
    submitUrl: string;
}>();

const page = usePage();

function emptyRow(): FormRow {
    return {
        ingredient_id: null,
        unit_id: null,
        quantity: 1,
        unit_price: 0,
        batch_code: '',
        expires_on: '',
    };
}

const maxDate = props.defaultDate;
const earliestDate = new Date(`${maxDate}T00:00:00Z`);
earliestDate.setUTCDate(earliestDate.getUTCDate() - 90);
const minDate = earliestDate.toISOString().slice(0, 10);

const branchId = ref<number | null>(props.branch?.id ?? null);
const supplierId = ref<number | null>(null);
const receivedAt = ref(props.defaultDate);
const reference = ref('');
const idempotencyKey = ref<string>(crypto.randomUUID());
const requestedIngredient = Number(
    new URLSearchParams(page.url.split('?')[1]).get('ingredient'),
);
const initialIngredient = props.ingredients.find(
    (ingredient) => ingredient.id === requestedIngredient,
);
const rows = ref<FormRow[]>([
    {
        ...emptyRow(),
        ingredient_id: initialIngredient?.id ?? null,
        unit_id: initialIngredient?.base_unit_id ?? null,
    },
]);
const submitting = ref(false);
const localError = ref('');

const branchOptions = props.branches.map((branch) => ({
    value: branch.id,
    label: `${branch.code} — ${branch.name}`,
}));

const supplierOptions = props.suppliers.map((supplier) => ({
    value: supplier.id,
    label: supplier.name,
}));

const unitOptions = props.units.map((unit) => ({
    value: unit.id,
    label: `${unit.code} — ${unit.name}`,
}));

const ingredientOptions = props.ingredients.map((ingredient) => ({
    value: ingredient.id,
    label: `${ingredient.name}${ingredient.unit ? ` (${ingredient.unit})` : ''}`,
}));

const errors = computed(() => page.props.errors as Record<string, string>);

const filledRows = computed(() =>
    rows.value.filter(
        (row) => row.ingredient_id !== null && Number(row.quantity) >= 1,
    ),
);

const grandTotal = computed(() =>
    filledRows.value.reduce(
        (sum, row) => sum + Number(row.quantity) * Number(row.unit_price),
        0,
    ),
);

const canSubmit = computed(
    () =>
        !submitting.value &&
        branchId.value !== null &&
        supplierId.value !== null &&
        filledRows.value.length > 0,
);

function setIngredient(row: FormRow, value: string | number | null): void {
    const id = value === null ? null : Number(value);
    row.ingredient_id = id;

    row.unit_id =
        props.ingredients.find((ingredient) => ingredient.id === id)
            ?.base_unit_id ?? null;
}

function addRow(): void {
    rows.value.push(emptyRow());
}

function removeRow(index: number): void {
    if (rows.value.length <= 1) {
        return;
    }

    rows.value.splice(index, 1);
}

function rowTotal(row: FormRow): string {
    return formatRupiah(Number(row.quantity) * Number(row.unit_price));
}

function submit(): void {
    localError.value = '';

    if (supplierId.value === null) {
        localError.value = 'Pilih pemasok terlebih dahulu.';
        return;
    }

    if (filledRows.value.length === 0) {
        localError.value = 'Isi minimal satu baris bahan dengan jumlah ≥ 1.';
        return;
    }

    router.post(
        props.submitUrl,
        {
            branch_id: branchId.value,
            supplier_id: supplierId.value,
            received_at: receivedAt.value,
            reference: reference.value || null,
            idempotency_key: idempotencyKey.value,
            items: filledRows.value.map((row) => ({
                ingredient_id: row.ingredient_id,
                unit_id: row.unit_id,
                quantity: Math.trunc(Number(row.quantity)),
                batch_code: row.batch_code || null,
                expires_on: row.expires_on || null,
                unit_price: Math.trunc(Number(row.unit_price)),
            })),
        },
        {
            preserveScroll: true,
            onStart: () => {
                submitting.value = true;
            },
            onFinish: () => {
                submitting.value = false;
            },
            onSuccess: () => {
                rows.value = [emptyRow()];
                reference.value = '';
                idempotencyKey.value = crypto.randomUUID();
            },
        },
    );
}
</script>

<template>
    <section
        class="rounded-2xl border border-line bg-white p-4 wrap-anywhere sm:p-6 [&_button]:text-base [&_label]:min-w-0 [&_label>span]:text-base"
    >
        <h2 class="text-xl font-semibold text-ink">Barang yang diterima</h2>
        <p class="mt-1 text-base text-muted">
            Stok bertambah setelah pemilik menyetujui pembelian. Pembayaran
            dicatat terpisah.
        </p>

        <form class="mt-4 space-y-4" @submit.prevent="submit">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Select
                    v-if="props.canChooseBranch && branchOptions.length > 0"
                    v-model="branchId"
                    label="Cabang"
                    :options="branchOptions"
                    :error="errors.branch_id"
                    required
                />
                <Select
                    v-model="supplierId"
                    label="Pemasok"
                    :options="supplierOptions"
                    placeholder="Pilih pemasok"
                    :error="errors.supplier_id"
                    required
                />
                <Input
                    v-model="receivedAt"
                    type="date"
                    label="Tanggal terima"
                    :min="minDate"
                    :max="maxDate"
                    :error="errors.received_at"
                    required
                />
                <Input
                    v-model="reference"
                    label="Nomor nota (opsional)"
                    placeholder="Contoh: INV-2026-001"
                    :error="errors.reference"
                />
            </div>

            <div class="space-y-3">
                <div
                    v-for="(row, index) in rows"
                    :key="index"
                    class="grid grid-cols-1 items-end gap-3 rounded-xl border border-line bg-canvas/50 p-3 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <Select
                        :model-value="row.ingredient_id"
                        label="Bahan"
                        :options="ingredientOptions"
                        placeholder="Pilih bahan"
                        :error="errors[`items.${index}.ingredient_id`]"
                        required
                        @update:model-value="setIngredient(row, $event ?? null)"
                    />
                    <Select
                        v-model="row.unit_id"
                        label="Satuan"
                        :options="unitOptions"
                        placeholder="Satuan"
                        :error="errors[`items.${index}.unit_id`]"
                        required
                    />
                    <Input
                        v-model="row.quantity"
                        type="number"
                        :min="1"
                        :step="1"
                        inputmode="numeric"
                        label="Jumlah"
                        :error="errors[`items.${index}.quantity`]"
                        required
                    />
                    <Input
                        v-model="row.unit_price"
                        type="number"
                        :min="0"
                        :step="1"
                        inputmode="numeric"
                        label="Harga satuan (Rp)"
                        :error="errors[`items.${index}.unit_price`]"
                        required
                    />
                    <details
                        class="sm:col-span-2"
                        :open="
                            !!(
                                errors[`items.${index}.batch_code`] ||
                                errors[`items.${index}.expires_on`]
                            )
                        "
                    >
                        <summary
                            class="min-h-12 cursor-pointer py-3 font-semibold text-brand hover:underline"
                        >
                            Nomor batch dan kedaluwarsa
                            {{
                                row.batch_code || row.expires_on
                                    ? '· ' + (row.batch_code || 'Belum lengkap')
                                    : '(opsional)'
                            }}
                        </summary>
                        <p class="mb-3 text-muted">
                            Jika ada, isi kedua data sesuai kemasan.
                        </p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <Input
                                v-model="row.batch_code"
                                label="Nomor batch"
                                :required="!!row.expires_on"
                                :error="errors[`items.${index}.batch_code`]"
                            />
                            <Input
                                v-model="row.expires_on"
                                label="Kedaluwarsa"
                                :min="receivedAt"
                                :required="!!row.batch_code"
                                type="date"
                                :error="errors[`items.${index}.expires_on`]"
                            />
                        </div>
                    </details>
                    <p
                        class="min-h-12 text-right text-sm leading-[3rem] font-semibold whitespace-nowrap text-ink tabular-nums"
                    >
                        {{ rowTotal(row) }}
                    </p>
                    <button
                        type="button"
                        v-if="rows.length > 1"
                        class="inline-flex min-h-12 items-center justify-center rounded-xl border border-line px-3 text-sm font-semibold text-muted transition hover:bg-white hover:text-danger disabled:cursor-not-allowed disabled:opacity-40"
                        @click="removeRow(index)"
                    >
                        Hapus
                    </button>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <Button
                    type="button"
                    variant="secondary"
                    :disabled="props.ingredients.length === 0"
                    @click="addRow"
                >
                    Tambah bahan
                </Button>
                <p class="text-sm text-muted">
                    Total pembelian
                    <span class="text-base font-bold text-ink tabular-nums">
                        {{ formatRupiah(grandTotal) }}
                    </span>
                </p>
            </div>

            <p
                v-if="props.ingredients.length === 0"
                class="text-sm text-warning"
            >
                Tambahkan bahan terlebih dahulu sebelum menerima barang.
            </p>
            <p
                v-if="localError"
                class="text-sm font-semibold text-danger"
                role="alert"
            >
                {{ localError }}
            </p>
            <p
                v-if="errors.items || errors.idempotency_key"
                role="alert"
                class="text-sm text-danger"
            >
                {{ errors.items || errors.idempotency_key }}
            </p>

            <Button type="submit" :disabled="!canSubmit">
                {{ submitting ? 'Mengirim…' : 'Ajukan penerimaan' }}
            </Button>
        </form>
    </section>
</template>
