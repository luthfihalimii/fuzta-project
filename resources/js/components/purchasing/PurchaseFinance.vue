<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { formatRupiah } from '@/lib/money';
import Button from '@/components/Button.vue';
import Input from '@/components/Input.vue';

export type Entry = {
    id: number;
    kind: string;
    posted_on: string;
    reference: string;
    amount: number;
    quantity: number | null;
    note: string | null;
    due_on: string | null;
    has_photo: boolean;
    purchase_item_id: number | null;
};
const props = defineProps<{
    purchase: {
        id: number;
        branch_id: number;
        total: number;
        received_at: string | null;
        items: {
            id: number;
            ingredient_name: string | null;
            unit_code: string | null;
            quantity: number;
        }[];
    };
    entries: Entry[];
    today: string;
}>();
const invoice = computed(() => props.entries.find((e) => e.kind === 'invoice'));
const balance = computed(() =>
    props.entries.reduce(
        (sum, e) =>
            sum +
            (['payment', 'return'].includes(e.kind) ? -e.amount : e.amount),
        0,
    ),
);
const names: Record<string, string> = {
    invoice: 'Konfirmasi faktur',
    payment: 'Pembayaran',
    return: 'Retur barang',
    credit: 'Dana kembali dari pemasok',
    photo: 'Lampirkan nota',
};
const form = useForm({
    branch_id: props.purchase.branch_id,
    purchase_id: props.purchase.id,
    kind: !invoice.value
        ? 'invoice'
        : balance.value > 0
          ? 'payment'
          : balance.value < 0
            ? 'credit'
            : 'photo',
    posted_on: props.today,
    due_on: props.purchase.received_at ?? '',
    reference: '',
    amount: '',
    quantity: 1,
    purchase_item_id: '',
    cash_movement_id: '',
    note: '',
    photo: null as File | null,
});
const file = ref<HTMLInputElement>();
function submit() {
    form.post('/admin/finance', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            form.kind =
                balance.value > 0
                    ? 'payment'
                    : balance.value < 0
                      ? 'credit'
                      : 'photo';
            if (file.value) file.value.value = '';
        },
    });
}
</script>
<template>
    <section class="space-y-4 rounded-2xl border border-line bg-white p-5">
        <h2 class="font-semibold">Faktur dan pembayaran</h2>
        <p v-if="!invoice">
            Status belum dikonfirmasi. Konfirmasi faktur sesuai total
            penerimaan, lalu catat pembayaran yang sudah dilakukan.
        </p>
        <p v-else>
            {{
                balance > 0
                    ? 'Sisa utang'
                    : balance < 0
                      ? 'Kredit pemasok'
                      : 'Lunas'
            }}
            · {{ formatRupiah(Math.abs(balance)) }} · Jatuh tempo
            {{ invoice.due_on }}
        </p>
        <div
            v-for="e in entries"
            :key="e.id"
            class="flex flex-wrap gap-2 border-b border-line py-2 text-sm"
        >
            <span
                >{{ e.posted_on }} · {{ names[e.kind] }} · {{ e.reference }} ·
                {{ formatRupiah(e.amount) }}</span
            >
            <span v-if="e.quantity"
                >{{ e.quantity }} ×
                {{
                    purchase.items.find((i) => i.id === e.purchase_item_id)
                        ?.ingredient_name
                }}</span
            ><span>{{ e.note }}</span>
            <a
                v-if="e.has_photo"
                class="text-brand underline"
                :href="'/admin/finance/' + e.id + '/photo'"
                >Unduh bukti</a
            >
        </div>
        <form @submit.prevent="submit" class="grid gap-3 sm:grid-cols-2">
            <label class="text-sm font-medium"
                >Transaksi<select
                    class="block min-h-12 w-full rounded-xl border border-field-line bg-white px-3"
                    v-model="form.kind"
                >
                    <option v-if="!invoice" value="invoice">
                        Konfirmasi faktur
                    </option>
                    <option v-if="invoice && balance > 0" value="payment">
                        Bayar pemasok
                    </option>
                    <option v-if="invoice" value="return">Retur barang</option>
                    <option v-if="invoice && balance < 0" value="credit">
                        Dana kembali dari pemasok
                    </option>
                    <option value="photo">Lampirkan nota</option>
                </select></label
            >
            <Input
                label="Nomor referensi unik"
                v-model="form.reference"
                required
            />
            <Input
                v-if="form.kind === 'invoice'"
                type="date"
                label="Jatuh tempo"
                v-model="form.due_on"
                required
            />
            <Input
                v-else
                type="date"
                label="Tanggal transaksi"
                v-model="form.posted_on"
                :max="today"
                required
            />
            <Input
                v-if="['payment', 'credit'].includes(form.kind)"
                label="Nominal (Rp)"
                v-model="form.amount"
                type="number"
                min="1"
                :max="Math.abs(balance)"
                required
            />
            <Input
                v-if="form.kind === 'payment'"
                label="ID kas keluar bila dibayar dari laci"
                v-model="form.cash_movement_id"
                type="number"
                min="1"
            />
            <template v-if="form.kind === 'return'"
                ><label class="text-sm font-medium"
                    >Baris pembelian<select
                        class="block min-h-12 w-full rounded-xl border border-field-line bg-white px-3"
                        v-model="form.purchase_item_id"
                        required
                    >
                        <option value="">Pilih bahan</option>
                        <option
                            v-for="i in purchase.items"
                            :key="i.id"
                            :value="i.id"
                        >
                            {{ i.ingredient_name }} · {{ i.quantity }}
                            {{ i.unit_code }}
                        </option>
                    </select></label
                >
                <Input
                    v-model="form.quantity"
                    label="Jumlah dalam satuan pembelian"
                    type="number"
                    min="1"
                    required
            /></template>
            <Input
                v-model="form.note"
                :label="form.kind === 'return' ? 'Alasan retur' : 'Catatan'"
                :required="form.kind === 'return'"
            />
            <label class="min-w-0 text-sm"
                >Foto bukti · JPG, PNG atau WebP hingga 4 MB<input
                    class="mt-2 block w-full"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    ref="file"
                    :required="form.kind === 'photo'"
                    @change="form.photo = file?.files?.[0] ?? null"
            /></label>
            <div class="sm:col-span-2">
                <p
                    v-for="error in form.errors"
                    :key="error"
                    role="alert"
                    class="text-danger"
                >
                    {{ error }}
                </p>
                <Button type="submit" :disabled="form.processing">{{
                    form.processing ? 'Menyimpan…' : 'Catat transaksi'
                }}</Button>
                <span
                    v-if="form.recentlySuccessful"
                    role="status"
                    class="text-success"
                >
                    Transaksi tercatat.</span
                >
            </div>
        </form>
    </section>
</template>
