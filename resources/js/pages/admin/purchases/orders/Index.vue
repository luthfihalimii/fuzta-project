<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import { formatRupiah } from '@/lib/money';

type Option = { id: number; name: string };
type OrderRow = {
    id: number;
    branch: string;
    supplier: string;
    created_date: string;
    total: number;
    status: string;
};

const props = defineProps<{
    orders: {
        data: OrderRow[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    branches: Option[];
    suppliers: Option[];
    ingredients: (Option & { base_unit_id: number })[];
    units: { id: number; code: string }[];
}>();

function line() {
    return {
        ingredient_id: null as number | null,
        unit_id: null as number | null,
        quantity: 1,
        unit_price: 0,
    };
}

const form = useForm({
    branch_id: props.branches[0]?.id ?? null,
    supplier_id: null as number | null,
    idempotency_key: crypto.randomUUID(),
    items: [line()],
});
const field =
    'mt-1 min-h-12 w-full rounded-xl border border-line bg-white px-3 text-sm text-ink';
const button =
    'inline-flex min-h-12 cursor-pointer items-center rounded-xl px-4 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-50';

function selectUnit(index: number) {
    const row = form.items[index];
    row.unit_id =
        props.ingredients.find(
            (ingredient) => ingredient.id === row.ingredient_id,
        )?.base_unit_id ?? null;
}
</script>

<template>
    <Head title="Purchase order" />
    <StaffLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-bold text-ink">Purchase order</h1>
                <Link
                    href="/admin/purchases"
                    :class="button"
                    class="border border-line bg-white hover:bg-canvas"
                    >Pembelian</Link
                >
            </div>
            <section
                class="rounded-2xl border border-line bg-white p-5"
                aria-labelledby="order-list"
            >
                <h2 id="order-list" class="mb-3 font-semibold text-ink">
                    Daftar PO
                </h2>
                <EmptyState
                    v-if="!orders.data.length"
                    title="Belum ada PO"
                    description="Buat draf dengan memilih cabang, pemasok, dan bahan."
                />
                <ul v-else class="divide-y divide-line">
                    <li
                        v-for="order in orders.data"
                        :key="order.id"
                        class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"
                    >
                        <div>
                            <Link
                                :href="`/admin/purchase-orders/${order.id}`"
                                class="inline-flex min-h-11 items-center font-semibold text-brand underline-offset-2 hover:underline"
                                >PO #{{ order.id }} · {{ order.supplier }}</Link
                            >
                            <p class="text-muted">
                                {{ order.branch }} · {{ order.created_date }}
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="font-semibold tabular-nums">
                                {{ formatRupiah(order.total) }}
                            </p>
                            <p class="text-muted">{{ order.status }}</p>
                        </div>
                    </li>
                </ul>
                <nav
                    v-if="orders.prev_page_url || orders.next_page_url"
                    aria-label="Halaman purchase order"
                    class="flex gap-2"
                >
                    <Link
                        v-if="orders.prev_page_url"
                        :href="orders.prev_page_url"
                        :class="button"
                        class="border border-line hover:bg-canvas"
                        >Sebelumnya</Link
                    >
                    <Link
                        v-if="orders.next_page_url"
                        :href="orders.next_page_url"
                        :class="button"
                        class="border border-line hover:bg-canvas"
                        >Berikutnya</Link
                    >
                </nav>
            </section>
            <form
                class="space-y-4 rounded-2xl border border-line bg-white p-5"
                @submit.prevent="form.post('/admin/purchase-orders')"
            >
                <h2 class="font-semibold text-ink">Buat draf PO</h2>
                <div
                    v-if="
                        !branches.length ||
                        !suppliers.length ||
                        !ingredients.length
                    "
                    class="text-sm text-muted"
                >
                    Draf memerlukan cabang aktif, pemasok aktif, dan bahan.
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="min-w-0 text-sm font-medium"
                        >Cabang
                        <select
                            v-model="form.branch_id"
                            required
                            :class="field"
                        >
                            <option :value="null" disabled>Pilih cabang</option>
                            <option
                                v-for="branch in branches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.name }}
                            </option>
                        </select>
                    </label>
                    <label class="min-w-0 text-sm font-medium"
                        >Pemasok
                        <select
                            v-model="form.supplier_id"
                            required
                            :class="field"
                        >
                            <option :value="null" disabled>
                                Pilih pemasok
                            </option>
                            <option
                                v-for="supplier in suppliers"
                                :key="supplier.id"
                                :value="supplier.id"
                            >
                                {{ supplier.name }}
                            </option>
                        </select>
                    </label>
                </div>
                <fieldset
                    v-for="(item, index) in form.items"
                    :key="index"
                    class="grid gap-3 rounded-xl border border-line p-3 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_1fr_auto] xl:items-end"
                >
                    <legend class="px-1 text-sm font-medium">
                        Baris {{ index + 1 }}
                    </legend>
                    <label class="min-w-0 text-sm"
                        >Bahan
                        <select
                            v-model="item.ingredient_id"
                            required
                            :class="field"
                            @change="selectUnit(index)"
                        >
                            <option :value="null" disabled>Pilih bahan</option>
                            <option
                                v-for="ingredient in ingredients"
                                :key="ingredient.id"
                                :value="ingredient.id"
                            >
                                {{ ingredient.name }}
                            </option>
                        </select>
                    </label>
                    <label class="min-w-0 text-sm"
                        >Satuan
                        <select v-model="item.unit_id" required :class="field">
                            <option :value="null" disabled>Pilih satuan</option>
                            <option
                                v-for="unit in units"
                                :key="unit.id"
                                :value="unit.id"
                            >
                                {{ unit.code }}
                            </option>
                        </select>
                    </label>
                    <label class="min-w-0 text-sm"
                        >Jumlah
                        <input
                            v-model.number="item.quantity"
                            type="number"
                            min="1"
                            required
                            :class="field"
                        />
                    </label>
                    <label class="min-w-0 text-sm"
                        >Harga satuan (Rp)
                        <input
                            v-model.number="item.unit_price"
                            type="number"
                            min="0"
                            required
                            :class="field"
                        />
                    </label>
                    <button
                        v-if="form.items.length > 1"
                        type="button"
                        :class="button"
                        class="justify-self-start text-danger hover:bg-danger/10"
                        :aria-label="`Hapus baris ${index + 1}`"
                        @click="form.items.splice(index, 1)"
                    >
                        Hapus
                    </button>
                </fieldset>
                <ul
                    v-if="form.hasErrors"
                    class="text-sm text-danger"
                    role="alert"
                >
                    <li v-for="(error, key) in form.errors" :key="key">
                        {{ error }}
                    </li>
                </ul>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        :class="button"
                        class="border border-line hover:bg-canvas"
                        @click="form.items.push(line())"
                    >
                        Tambah bahan
                    </button>
                    <button
                        type="submit"
                        :class="button"
                        class="bg-brand text-white hover:bg-brand/90"
                        :disabled="
                            form.processing ||
                            !branches.length ||
                            !suppliers.length ||
                            !ingredients.length
                        "
                    >
                        {{ form.processing ? 'Menyimpan…' : 'Simpan draf' }}
                    </button>
                </div>
            </form>
        </div>
    </StaffLayout>
</template>
