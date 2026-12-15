<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import { formatRupiah } from '@/lib/money';

type Option = { id: number; name: string };
type Filters = {
    branch?: number;
    ingredient?: number;
    supplier?: number;
    from?: string;
    to?: string;
};
type Price = {
    purchase_item_id: number;
    purchase_id: number;
    received_at: string;
    reference: string | null;
    supplier_name: string;
    ingredient_name: string;
    branch_name: string;
    quantity: number;
    purchase_unit: string;
    unit_price: number;
    base_unit: string | null;
    base_unit_price: string | null;
};

const props = defineProps<{
    filters: Filters;
    branches: Option[];
    ingredients: Option[];
    suppliers: (Option & { is_active: boolean })[];
    prices: {
        data: Price[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();

const form = useForm({
    branch: props.filters.branch ?? '',
    ingredient: props.filters.ingredient ?? '',
    supplier: props.filters.supplier ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeZone: 'UTC',
});
const numberFormat = new Intl.NumberFormat('id-ID');

function formatBasePrice(value: string): string {
    const [whole = '0', fraction = ''] = value.split('.');
    const decimals = fraction.replace(/0+$/, '');
    return `Rp ${numberFormat.format(BigInt(whole))}${decimals ? `,${decimals}` : ''}`;
}
</script>

<template>
    <Head title="Riwayat harga pemasok" />
    <StaffLayout>
        <div class="space-y-5">
            <Link
                href="/admin/purchases"
                class="text-sm font-semibold text-brand underline"
            >
                Kembali ke pembelian
            </Link>
            <h1 class="text-2xl font-bold text-ink">Riwayat harga pemasok</h1>

            <form
                class="grid gap-3 rounded-2xl border border-line bg-white p-4 sm:grid-cols-2 lg:grid-cols-3"
                @submit.prevent="
                    form.get('/admin/purchases/prices', {
                        preserveScroll: true,
                    })
                "
            >
                <div class="grid gap-1 text-sm font-medium">
                    <label for="price-branch">Cabang</label>
                    <select
                        id="price-branch"
                        v-model="form.branch"
                        class="min-h-12 rounded-lg border border-line px-3"
                    >
                        <option value="">Semua cabang</option>
                        <option
                            v-for="option in branches"
                            :key="option.id"
                            :value="option.id"
                        >
                            {{ option.name }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-1 text-sm font-medium">
                    <label for="price-ingredient">Bahan</label>
                    <select
                        id="price-ingredient"
                        v-model="form.ingredient"
                        class="min-h-12 rounded-lg border border-line px-3"
                    >
                        <option value="">Semua bahan</option>
                        <option
                            v-for="option in ingredients"
                            :key="option.id"
                            :value="option.id"
                        >
                            {{ option.name }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-1 text-sm font-medium">
                    <label for="price-supplier">Pemasok</label>
                    <select
                        id="price-supplier"
                        v-model="form.supplier"
                        class="min-h-12 rounded-lg border border-line px-3"
                    >
                        <option value="">Semua pemasok</option>
                        <option
                            v-for="option in suppliers"
                            :key="option.id"
                            :value="option.id"
                        >
                            {{ option.name
                            }}{{ option.is_active ? '' : ' (nonaktif)' }}
                        </option>
                    </select>
                </div>
                <label class="grid gap-1 text-sm font-medium">
                    Dari tanggal penerimaan
                    <input
                        v-model="form.from"
                        type="date"
                        class="min-h-12 rounded-lg border border-line px-3"
                    />
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Sampai tanggal penerimaan
                    <input
                        v-model="form.to"
                        :min="form.from || undefined"
                        type="date"
                        class="min-h-12 rounded-lg border border-line px-3"
                    />
                </label>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="min-h-12 cursor-pointer self-end rounded-xl bg-brand px-4 text-sm font-semibold text-white hover:bg-brand/90 disabled:opacity-60"
                >
                    {{ form.processing ? 'Memuat harga…' : 'Terapkan filter' }}
                </button>
                <p
                    v-if="form.hasErrors"
                    role="alert"
                    class="text-sm text-danger sm:col-span-2 lg:col-span-3"
                >
                    {{ Object.values(form.errors).join(' ') }}
                </p>
            </form>

            <section class="rounded-2xl border border-line bg-white">
                <EmptyState
                    v-if="prices.data.length === 0"
                    class="p-5"
                    title="Belum ada harga dalam hasil ini"
                    description="Coba ubah filter atau pilih periode lain."
                />
                <div
                    v-else
                    tabindex="0"
                    aria-label="Tabel riwayat harga pemasok"
                    class="overflow-x-auto"
                >
                    <table class="w-full min-w-[55rem] text-left text-sm">
                        <thead class="bg-canvas text-muted">
                            <tr>
                                <th scope="col" class="p-4">Penerimaan</th>
                                <th scope="col" class="p-4">Bahan</th>
                                <th scope="col" class="p-4">Pemasok</th>
                                <th scope="col" class="p-4">Cabang</th>
                                <th scope="col" class="p-4">Harga pembelian</th>
                                <th scope="col" class="p-4">
                                    Harga per satuan dasar
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr
                                v-for="row in prices.data"
                                :key="row.purchase_item_id"
                            >
                                <td class="p-4">
                                    <Link
                                        :href="`/admin/purchases/${row.purchase_id}`"
                                        class="font-medium text-brand underline"
                                    >
                                        {{
                                            row.reference ||
                                            `Penerimaan #${row.purchase_id}`
                                        }}
                                    </Link>
                                    <div class="text-xs text-muted">
                                        {{
                                            dateFormat.format(
                                                new Date(
                                                    `${row.received_at}T00:00:00Z`,
                                                ),
                                            )
                                        }}
                                    </div>
                                </td>
                                <td class="p-4 font-medium">
                                    {{ row.ingredient_name }}
                                </td>
                                <td class="p-4">{{ row.supplier_name }}</td>
                                <td class="p-4">{{ row.branch_name }}</td>
                                <td class="p-4 tabular-nums">
                                    {{ formatRupiah(row.unit_price) }} /
                                    {{ row.purchase_unit }}
                                    <div class="text-xs text-muted">
                                        {{ numberFormat.format(row.quantity) }}
                                        {{ row.purchase_unit }} diterima
                                    </div>
                                </td>
                                <td class="p-4 tabular-nums">
                                    <span v-if="row.base_unit_price !== null">
                                        {{
                                            formatBasePrice(row.base_unit_price)
                                        }}
                                        / {{ row.base_unit }}
                                    </span>
                                    <span v-else class="text-muted"
                                        >Konversi historis tidak tersedia</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <nav
                    v-if="prices.prev_page_url || prices.next_page_url"
                    aria-label="Halaman riwayat harga"
                    class="flex justify-between gap-4 border-t border-line p-4 text-sm font-semibold text-brand"
                >
                    <Link
                        v-if="prices.prev_page_url"
                        :href="prices.prev_page_url"
                        class="underline"
                        >Sebelumnya</Link
                    >
                    <Link
                        v-if="prices.next_page_url"
                        :href="prices.next_page_url"
                        class="ms-auto underline"
                        >Berikutnya</Link
                    >
                </nav>
            </section>
        </div>
    </StaffLayout>
</template>
