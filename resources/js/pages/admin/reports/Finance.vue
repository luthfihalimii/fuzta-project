<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import Button from '@/components/Button.vue';
import Input from '@/components/Input.vue';
import { formatRupiah } from '@/lib/money';
import type { BranchOption } from '@/lib/order';

const metrics = {
    gross: 'Omzet',
    orders: 'Pesanan',
    average: 'Rata-rata belanja',
    net: 'Pendapatan menu bersih',
    cost: 'HPP yang diketahui',
    incomplete: 'Pesanan tanpa HPP lengkap',
    expenses: 'Pengeluaran operasional',
    profit: 'Estimasi laba operasional',
    received: 'Dana diterima',
    refunds: 'Refund pelanggan',
    voids: 'Pembatalan berbayar',
    supplier_paid: 'Pembayaran pemasok',
    credits: 'Dana kembali dari pemasok',
    cash: 'Arus kas bersih tercatat',
};
type Period = Record<keyof typeof metrics, number | null> & {
    from: string;
    to: string;
    menus: {
        name: string;
        revenue: number;
        cost: number | null;
        margin: number | null;
    }[];
    categories: { name: string; amount: number }[];
};
const props = defineProps<{
    branch: number;
    branches: BranchOption[];
    today: string;
    current: Period;
    previous: Period;
    bills: {
        id: number;
        name: string;
        reference: string | null;
        total: number;
        balance: number | null;
        due_on: string | null;
    }[];
    entries: {
        id: number;
        posted_on: string;
        kind: string;
        reference: string;
        amount: number;
        category: string | null;
        purchase_id: number | null;
        has_photo: boolean;
        note: string | null;
        cash_movement_id: number | null;
    }[];
}>();
const filter = ref({
    branch: props.branch,
    from: props.current.from,
    to: props.current.to,
});
const busy = ref(false);
const error = ref('');
function apply() {
    busy.value = true;
    router.get('/admin/finance', filter.value, {
        onError: (e) => (error.value = Object.values(e)[0]),
        onFinish: () => (busy.value = false),
    });
}
const exportUrl =
    '/admin/finance.xlsx?' +
    new URLSearchParams({
        branch: String(props.branch),
        from: props.current.from,
        to: props.current.to,
    });
const form = useForm({
    branch_id: props.branch,
    kind: 'expense',
    reference: '',
    category: '',
    amount: '',
    posted_on: props.today,
    cash_movement_id: '',
    note: '',
    photo: null as File | null,
});
const file = ref<HTMLInputElement>();
function save() {
    form.post('/admin/finance', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            if (file.value) file.value.value = '';
        },
    });
}
const labels: Record<string, string> = {
    expense: 'Pengeluaran',
    invoice: 'Faktur',
    payment: 'Pembayaran',
    return: 'Retur',
    credit: 'Dana kembali',
    photo: 'Nota',
};
function display(key: keyof typeof metrics, value: number | null) {
    if (value === null) return 'Belum lengkap';
    return key === 'orders' || key === 'incomplete'
        ? String(value)
        : formatRupiah(value);
}
</script>
<template>
    <Head title="Keuangan" />
    <StaffLayout>
        <div class="space-y-5">
            <header class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold">Keuangan</h1>
                    <p class="text-sm text-muted">
                        {{ branches.find((b) => b.id === branch)?.name }} ·
                        {{ current.from }} hingga {{ current.to }} WIB
                    </p>
                </div>
                <a
                    :href="exportUrl"
                    class="inline-flex min-h-12 items-center rounded-xl border border-line bg-white px-4 font-semibold text-brand"
                    >Unduh Excel</a
                >
            </header>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="apply"
            >
                <label class="text-sm font-medium"
                    >Cabang<select
                        v-model="filter.branch"
                        class="block min-h-12 rounded-xl border border-field-line bg-white px-3"
                    >
                        <option v-for="b in branches" :key="b.id" :value="b.id">
                            {{ b.name }}
                        </option>
                    </select></label
                >
                <Input
                    label="Mulai"
                    type="date"
                    v-model="filter.from"
                    required
                />
                <Input
                    label="Sampai"
                    type="date"
                    v-model="filter.to"
                    :min="filter.from"
                    required
                />
                <Button type="submit" :disabled="busy">{{
                    busy ? 'Memuat…' : 'Terapkan'
                }}</Button>
                <p v-if="error" role="alert" class="text-danger">{{ error }}</p>
            </form>
            <div class="grid gap-3 md:grid-cols-3">
                <div
                    v-for="key in ['gross', 'profit', 'cash'] as const"
                    :key="key"
                    class="rounded-2xl border border-line bg-white p-5"
                >
                    <p class="text-sm text-muted">{{ metrics[key] }}</p>
                    <p class="mt-1 text-xl font-bold">
                        {{ display(key, current[key]) }}
                    </p>
                </div>
            </div>
            <section
                class="space-y-3 overflow-x-auto rounded-2xl border border-line bg-white p-5"
            >
                <h2 class="font-semibold">Laba rugi dan arus kas</h2>
                <p class="text-sm text-muted">
                    Laba memakai pendapatan menu setelah potongan dan refund,
                    dikurangi estimasi biaya bahan dan beban tercatat. Ongkir
                    tidak masuk laba. Arus kas mengikuti tanggal uang berpindah.
                    Pembelian tempo baru mengurangi kas saat dibayar.
                </p>
                <p v-if="current.incomplete" role="status" class="text-danger">
                    Ada {{ current.incomplete }} pesanan tanpa data biaya
                    lengkap. Periksa resep, persiapan dan harga penerimaan.
                </p>
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th>Indikator</th>
                            <th>Periode ini</th>
                            <th>
                                Sebelumnya · {{ previous.from }} hingga
                                {{ previous.to }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(label, key) in metrics"
                            :key="key"
                            class="border-t border-line"
                        >
                            <td class="py-2">{{ label }}</td>
                            <td class="font-semibold">
                                {{ display(key, current[key]) }}
                            </td>
                            <td>{{ display(key, previous[key]) }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>
            <section
                class="space-y-3 overflow-x-auto rounded-2xl border border-line bg-white p-5"
            >
                <h2 class="font-semibold">Margin bahan per menu</h2>
                <p class="text-sm text-muted">
                    Pendapatan bersih dibagi sesuai nilai tiap baris. Biaya
                    mengikuti resep saat pemesanan dan estimasi harga bahan saat
                    dipakai. Tanda — berarti data belum lengkap.
                </p>
                <p v-if="!current.menus.length">Belum ada penjualan menu.</p>
                <table v-else class="w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th>Menu</th>
                            <th>Pendapatan</th>
                            <th>HPP</th>
                            <th>Margin</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(row, index) in current.menus"
                            :key="index"
                            class="border-t border-line"
                        >
                            <td class="py-2">{{ row.name }}</td>
                            <td>{{ formatRupiah(row.revenue) }}</td>
                            <td>
                                {{
                                    row.cost === null
                                        ? '—'
                                        : formatRupiah(row.cost)
                                }}
                            </td>
                            <td>
                                {{
                                    row.margin === null
                                        ? '—'
                                        : formatRupiah(row.margin)
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
            <section
                class="space-y-3 rounded-2xl border border-line bg-white p-5"
            >
                <div class="flex flex-wrap justify-between">
                    <h2 class="font-semibold">
                        Utang dan kredit pemasok saat ini
                    </h2>
                    <Link
                        :href="'/admin/purchases?branch=' + branch"
                        class="text-brand"
                        >Semua pembelian</Link
                    >
                </div>
                <p class="text-sm text-muted">
                    Daftar ini mencakup seluruh tanggal. Konfirmasi faktur dan
                    catat pembayaran lama agar saldo lengkap.
                </p>
                <p v-if="!bills.length">Tidak ada tagihan terbuka.</p>
                <Link
                    v-for="b in bills"
                    :key="b.id"
                    :href="'/admin/purchases/' + b.id"
                    class="flex flex-wrap justify-between gap-2 border-t border-line py-3 text-sm"
                >
                    <span class="font-medium text-brand"
                        >#{{ b.id }} · {{ b.name }} · {{ b.reference }}</span
                    >
                    <span v-if="b.balance === null"
                        >Belum dikonfirmasi · {{ formatRupiah(b.total) }}</span
                    >
                    <span v-else-if="b.balance < 0"
                        >Kredit {{ formatRupiah(-b.balance) }}</span
                    >
                    <span
                        v-else
                        :class="
                            b.due_on && b.due_on <= today
                                ? 'font-semibold text-danger'
                                : ''
                        "
                        >{{ formatRupiah(b.balance) }} ·
                        {{
                            b.due_on && b.due_on < today
                                ? 'Lewat tempo'
                                : 'Jatuh tempo'
                        }}
                        {{ b.due_on }}</span
                    ></Link
                >
            </section>
            <section
                class="space-y-3 rounded-2xl border border-line bg-white p-5"
            >
                <h2 class="font-semibold">Pengeluaran operasional</h2>
                <p class="text-sm text-muted">
                    Catat tiap pembayaran, termasuk biaya rutin. Untuk
                    pengeluaran dari laci, tautkan ID kas keluar yang sudah
                    dicatat. Gunakan halaman pembelian untuk pembayaran pemasok.
                </p>
                <div class="flex flex-wrap gap-3 text-sm">
                    <span v-for="c in current.categories" :key="c.name"
                        >{{ c.name }} · {{ formatRupiah(c.amount) }}</span
                    >
                </div>
                <form
                    @submit.prevent="save"
                    class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                >
                    <Input
                        label="Kategori"
                        placeholder="Sewa, gaji, biaya QRIS…"
                        required
                        v-model="form.category"
                    />
                    <Input
                        label="Tanggal bayar"
                        type="date"
                        required
                        v-model="form.posted_on"
                        :max="today"
                    />
                    <Input
                        label="Nominal (Rp)"
                        type="number"
                        min="1"
                        required
                        v-model="form.amount"
                    />
                    <Input
                        label="Nomor bukti unik"
                        required
                        v-model="form.reference"
                    />
                    <Input
                        label="ID kas keluar bila dari laci"
                        type="number"
                        min="1"
                        v-model="form.cash_movement_id"
                    />
                    <Input label="Catatan" v-model="form.note" />
                    <label class="min-w-0 text-sm"
                        >Foto bukti hingga 4 MB<input
                            type="file"
                            ref="file"
                            class="mt-2 block w-full"
                            accept="image/jpeg,image/png,image/webp"
                            @change="form.photo = file?.files?.[0] ?? null"
                    /></label>
                    <div class="self-end">
                        <Button type="submit" :disabled="form.processing">{{
                            form.processing ? 'Menyimpan…' : 'Catat pengeluaran'
                        }}</Button>
                    </div>
                    <div>
                        <p
                            class="text-danger"
                            role="alert"
                            v-for="err in form.errors"
                            :key="err"
                        >
                            {{ err }}
                        </p>
                        <p
                            class="text-success"
                            role="status"
                            v-if="form.recentlySuccessful"
                        >
                            Pengeluaran tercatat.
                        </p>
                    </div>
                </form>
            </section>
            <section class="rounded-2xl border border-line bg-white p-5">
                <h2 class="mb-3 font-semibold">Riwayat beban dan pemasok</h2>
                <p v-if="!entries.length" class="text-muted">
                    Belum ada transaksi pada periode ini.
                </p>
                <div
                    v-for="e in entries"
                    :key="e.id"
                    class="flex flex-wrap gap-3 border-t border-line py-3 text-sm"
                >
                    <span
                        >{{ e.posted_on }} · {{ labels[e.kind] }}
                        {{ e.category }} · {{ e.reference }}</span
                    ><strong>{{ formatRupiah(e.amount) }}</strong
                    ><span>{{ e.note }}</span>
                    <span v-if="e.cash_movement_id"
                        >Kas #{{ e.cash_movement_id }}</span
                    >
                    <Link
                        v-if="e.purchase_id"
                        class="text-brand"
                        :href="'/admin/purchases/' + e.purchase_id"
                        >Pembelian #{{ e.purchase_id }}</Link
                    >
                    <a
                        v-if="e.has_photo"
                        :href="'/admin/finance/' + e.id + '/photo'"
                        class="text-brand underline"
                        >Unduh bukti</a
                    >
                </div>
            </section>
        </div>
    </StaffLayout>
</template>
