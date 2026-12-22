<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import Button from '@/components/Button.vue';
import Input from '@/components/Input.vue';
import { formatJakartaDate as date } from '@/lib/date';
import { formatRupiah } from '@/lib/money';
import type { BranchOption } from '@/lib/order';

const metrics = {
    gross: 'Total penjualan',
    orders: 'Pesanan',
    average: 'Rata-rata belanja',
    net: 'Pendapatan menu bersih',
    cost: 'Biaya bahan yang diketahui',
    incomplete: 'Pesanan dengan biaya belum lengkap',
    expenses: 'Pengeluaran operasional',
    profit: 'Perkiraan laba atau rugi',
    received: 'Dana diterima',
    refunds: 'Uang kembali ke pelanggan',
    voids: 'Pembatalan berbayar',
    supplier_paid: 'Pembayaran pemasok',
    credits: 'Dana kembali dari pemasok',
    cash: 'Perubahan kas',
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
const showExpense = ref(false);
const savedDate = ref('');
const history = ref<HTMLDetailsElement>();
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
            savedDate.value = form.posted_on;
            form.reset();
            if (history.value) history.value.open = true;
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
    if (key === 'profit') {
        if (value === 0) return 'Impas';
        return (value < 0 ? 'Rugi ' : 'Laba ') + formatRupiah(Math.abs(value));
    }
    if (key === 'cash') {
        if (value === 0) return 'Tidak berubah';
        return (
            (value < 0 ? 'Berkurang ' : 'Bertambah ') +
            formatRupiah(Math.abs(value))
        );
    }
    return key === 'orders' || key === 'incomplete'
        ? String(value)
        : formatRupiah(value);
}
</script>
<template>
    <Head title="Keuangan" />
    <StaffLayout>
        <div
            class="mx-auto max-w-5xl space-y-5 wrap-anywhere tabular-nums [&_button]:text-base [&_label]:min-w-0 [&_label>span]:text-base [&_summary]:cursor-pointer [&_summary]:py-4 [&_summary]:text-lg [&_summary]:font-semibold [&_summary]:text-brand [&_summary:hover]:underline"
        >
            <header class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold">Keuangan</h1>
                    <p class="font-semibold">
                        {{ branches.find((b) => b.id === branch)?.name }}
                    </p>
                    <p class="text-muted">
                        {{ date(current.from) }} sampai {{ date(current.to) }}
                    </p>
                </div>
                <Button
                    :aria-expanded="showExpense"
                    aria-controls="expense"
                    @click="showExpense = !showExpense"
                    >{{
                        showExpense ? 'Tutup formulir' : 'Catat pengeluaran'
                    }}</Button
                >
            </header>
            <section
                id="expense"
                v-show="showExpense"
                class="space-y-3 rounded-2xl border border-line bg-white p-4 sm:p-6"
            >
                <h2 class="text-xl font-semibold">Catat pengeluaran</h2>
                <p>
                    Untuk biaya seperti sewa atau gaji. Catat pembayaran pemasok
                    di
                    <Link
                        class="font-semibold text-brand underline"
                        :href="'/admin/purchases?branch=' + branch"
                        >Pembelian</Link
                    >.
                </p>
                <form
                    @submit.prevent="save"
                    class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3"
                >
                    <Input
                        label="Kategori pengeluaran"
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
                        inputmode="numeric"
                        type="number"
                        min="1"
                        required
                        v-model="form.amount"
                    />
                    <Input
                        label="Nomor bukti unik"
                        placeholder="Misalnya SEWA-001"
                        required
                        v-model="form.reference"
                    />
                    <details
                        class="sm:col-span-full"
                        :open="
                            !!(
                                form.errors.cash_movement_id ||
                                form.errors.photo ||
                                form.errors.note
                            )
                        "
                    >
                        <summary
                            class="cursor-pointer py-3 font-semibold text-brand hover:underline"
                        >
                            Kas dari laci, catatan atau foto (opsional)
                        </summary>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Input
                                label="Nomor kas keluar di laporan shift"
                                type="number"
                                min="1"
                                v-model="form.cash_movement_id"
                            />
                            <Input label="Catatan" v-model="form.note" />
                            <label class="min-w-0 text-base"
                                >Foto bukti hingga 4 MB<input
                                    type="file"
                                    ref="file"
                                    class="mt-2 block w-full"
                                    accept="image/jpeg,image/png,image/webp"
                                    @change="
                                        form.photo = file?.files?.[0] ?? null
                                    "
                            /></label>
                        </div>
                    </details>
                    <div
                        class="flex flex-wrap items-center gap-3 sm:col-span-full"
                    >
                        <strong v-if="Number(form.amount) > 0"
                            >Jumlah
                            {{ formatRupiah(Number(form.amount)) }}</strong
                        >
                        <Button type="submit" :disabled="form.processing">{{
                            form.processing
                                ? 'Menyimpan…'
                                : 'Simpan pengeluaran'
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
                            Pengeluaran tersimpan.
                            <span
                                v-if="
                                    savedDate < current.from ||
                                    savedDate > current.to
                                "
                                >Periksa tanggal laporan jika transaksi belum
                                muncul.</span
                            >
                        </p>
                    </div>
                </form>
            </section>
            <section
                class="rounded-2xl border border-line bg-white px-4 sm:px-6"
            >
                <details :open="!!error">
                    <summary>Ubah cabang atau tanggal</summary>
                    <form
                        class="grid grid-cols-1 items-end gap-3 pb-4 sm:grid-cols-2 xl:grid-cols-4"
                        @submit.prevent="apply"
                    >
                        <label class="text-base font-medium"
                            >Cabang<select
                                v-model="filter.branch"
                                class="block min-h-12 w-full rounded-xl border border-field-line bg-white px-3"
                            >
                                <option
                                    v-for="b in branches"
                                    :key="b.id"
                                    :value="b.id"
                                >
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
                            busy ? 'Memuat…' : 'Tampilkan laporan'
                        }}</Button>
                        <p v-if="error" role="alert" class="text-danger">
                            {{ error }}
                        </p>
                    </form>
                </details>
                <dl class="divide-y divide-line border-y border-line">
                    <div
                        v-for="key in [
                            'gross',
                            'expenses',
                            'profit',
                            'cash',
                        ] as const"
                        :key="key"
                        class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-3"
                        :class="key === 'profit' ? 'text-xl font-bold' : ''"
                    >
                        <dt>{{ metrics[key] }}</dt>
                        <dd
                            class="ml-auto font-semibold"
                            :class="
                                (current[key] ?? 0) < 0 ? 'text-danger' : ''
                            "
                        >
                            {{ display(key, current[key]) }}
                        </dd>
                    </div>
                </dl>
                <p
                    v-if="current.incomplete"
                    role="status"
                    class="mt-3 text-danger"
                >
                    Laba belum bisa dihitung. Periksa resep dan harga bahan
                    untuk {{ current.incomplete }} pesanan.
                </p>
                <p class="my-3 text-muted">
                    Laba sudah memperhitungkan diskon, pengembalian uang, biaya
                    bahan dan pengeluaran yang dicatat. Ongkos kirim tidak
                    dihitung.
                </p>
            </section>
            <section
                class="divide-y divide-line rounded-2xl border border-line bg-white px-4 sm:px-6"
            >
                <details
                    :open="
                        bills.some(
                            (b) =>
                                b.balance !== null &&
                                b.balance > 0 &&
                                b.due_on &&
                                b.due_on <= today,
                        )
                    "
                >
                    <summary>Tagihan pemasok ({{ bills.length }})</summary>
                    <p v-if="!bills.length">Tidak ada tagihan terbuka.</p>
                    <p v-else>
                        Pilih pembelian untuk mencatat pembayaran atau retur.
                        Daftar ini mencakup semua tanggal.
                    </p>
                    <Link
                        class="inline-block py-3 font-semibold text-brand underline"
                        :href="'/admin/purchases?branch=' + branch"
                        >Semua pembelian</Link
                    >
                    <Link
                        v-for="b in bills"
                        :key="b.id"
                        :href="'/admin/purchases/' + b.id"
                        class="flex flex-wrap justify-between gap-2 border-t border-line py-3 text-base"
                    >
                        <span class="font-medium text-brand underline"
                            >#{{ b.id }} · {{ b.name }}
                            {{ b.reference ? '· ' + b.reference : '' }}</span
                        >
                        <span v-if="b.balance === null"
                            >Periksa nota · {{ formatRupiah(b.total) }}</span
                        >
                        <span v-else-if="b.balance < 0"
                            >Pemasok perlu mengembalikan
                            {{ formatRupiah(-b.balance) }}</span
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
                            {{ b.due_on ? date(b.due_on) : '' }}</span
                        ></Link
                    >
                </details>
                <details ref="history">
                    <summary>Riwayat pengeluaran dan pembayaran</summary>
                    <p
                        class="mb-3"
                        v-for="c in current.categories"
                        :key="c.name"
                    >
                        {{ c.name }} · {{ formatRupiah(c.amount) }}
                    </p>
                    <p v-if="!entries.length" class="text-muted">
                        Belum ada transaksi pada periode ini.
                    </p>
                    <div
                        v-for="e in entries"
                        :key="e.id"
                        class="flex flex-wrap gap-3 border-t border-line py-3 text-base"
                    >
                        <span
                            >{{ date(e.posted_on) }} · {{ labels[e.kind] }}
                            {{ e.category }} · {{ e.reference }}</span
                        ><strong v-if="e.kind !== 'photo'">{{
                            formatRupiah(e.amount)
                        }}</strong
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
                </details>
                <details>
                    <summary>Bandingkan dengan periode sebelumnya</summary>
                    <p class="pb-3 text-muted">
                        Periode sebelumnya {{ date(previous.from) }} sampai
                        {{ date(previous.to) }}. Pembelian tempo mengurangi uang
                        saat dibayar.
                    </p>
                    <dl>
                        <div
                            v-for="(label, key) in metrics"
                            :key="key"
                            class="grid grid-cols-1 gap-1 border-t border-line py-3 sm:grid-cols-3"
                        >
                            <dt class="font-semibold">{{ label }}</dt>
                            <dd>Kini {{ display(key, current[key]) }}</dd>
                            <dd class="text-muted">
                                Sebelumnya {{ display(key, previous[key]) }}
                            </dd>
                        </div>
                    </dl>
                </details>
                <details>
                    <summary>Penjualan dan biaya bahan per menu</summary>
                    <p v-if="!current.menus.length" class="pb-4">
                        Belum ada penjualan menu pada periode ini.
                    </p>
                    <p v-else class="pb-3 text-muted">
                        Sisa penjualan dihitung setelah biaya bahan, sebelum
                        biaya usaha lain. Biaya mengikuti resep saat dipesan dan
                        perkiraan harga bahan saat dipakai.
                    </p>
                    <div
                        v-for="(row, index) in current.menus"
                        :key="index"
                        class="grid gap-1 border-t border-line py-3 sm:grid-cols-2"
                    >
                        <strong>{{ row.name }}</strong
                        ><span
                            >Penjualan bersih
                            {{ formatRupiah(row.revenue) }}</span
                        >
                        <span>Biaya bahan {{ display('cost', row.cost) }}</span
                        ><strong
                            >Sisa
                            {{
                                row.margin === null
                                    ? 'belum diketahui'
                                    : formatRupiah(row.margin)
                            }}</strong
                        >
                    </div>
                </details>
            </section>
            <a
                :href="exportUrl"
                class="inline-block py-3 font-semibold text-brand underline"
                >Unduh Excel</a
            >
        </div></StaffLayout
    >
</template>
