<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { formatJakartaDate } from '@/lib/date';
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
    payment: 'Catat pembayaran',
    return: 'Retur barang',
    credit: 'Dana kembali dari pemasok',
    photo: 'Lampirkan nota',
};
const nextAction = computed(() =>
    !invoice.value
        ? 'invoice'
        : balance.value > 0
          ? 'payment'
          : balance.value < 0
            ? 'credit'
            : 'photo',
);
const form = useForm({
    branch_id: props.purchase.branch_id,
    purchase_id: props.purchase.id,
    kind: nextAction.value,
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
const showExtras = ref(false);
function submit() {
    form.post('/admin/finance', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            form.kind = nextAction.value;
            showExtras.value = false;
            if (file.value) file.value.value = '';
        },
    });
}
</script>
<template>
    <section
        class="space-y-4 rounded-2xl border border-line bg-white p-4 sm:p-6 [&_button]:text-base [&_label]:min-w-0 [&_label>span]:text-base"
    >
        <h2 class="text-xl font-semibold">Pembayaran pemasok</h2>
        <p v-if="!invoice">
            Pembayaran belum diketahui. Konfirmasi jumlah pada nota dahulu, lalu
            catat uang yang sudah dibayarkan.
        </p>
        <p v-else-if="balance > 0">
            <strong>Sisa utang {{ formatRupiah(balance) }}</strong>
            <span v-if="invoice.due_on"
                >· Jatuh tempo {{ formatJakartaDate(invoice.due_on) }}</span
            >
        </p>
        <p v-else-if="balance < 0">
            Pemasok perlu mengembalikan
            <strong>{{ formatRupiah(-balance) }}</strong
            >.
        </p>
        <div v-else class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xl font-bold text-brand">Lunas</p>
            <Button
                variant="secondary"
                :aria-expanded="showExtras"
                @click="showExtras = !showExtras"
            >
                {{
                    showExtras
                        ? 'Tutup formulir'
                        : 'Lampirkan nota atau retur barang'
                }}
            </Button>
        </div>
        <p v-if="form.recentlySuccessful" role="status" class="text-success">
            Transaksi tercatat.
        </p>
        <form
            v-if="!invoice || balance !== 0 || showExtras"
            @submit.prevent="submit"
            class="grid grid-cols-1 gap-4 sm:grid-cols-2"
        >
            <label class="text-base font-medium"
                >Apa yang ingin dicatat?<select
                    class="block min-h-12 w-full rounded-xl border border-field-line bg-white px-3"
                    v-model="form.kind"
                    @change="
                        form.reset(
                            'amount',
                            'quantity',
                            'reference',
                            'note',
                            'cash_movement_id',
                            'purchase_item_id',
                            'posted_on',
                            'due_on',
                        );
                        form.clearErrors();
                    "
                >
                    <option v-if="!invoice" value="invoice">
                        Konfirmasi faktur
                    </option>
                    <option v-if="invoice && balance > 0" value="payment">
                        Catat pembayaran
                    </option>
                    <option v-if="invoice" value="return">
                        Kembalikan barang
                    </option>
                    <option v-if="invoice && balance < 0" value="credit">
                        Dana kembali dari pemasok
                    </option>
                    <option value="photo">Lampirkan nota</option>
                </select></label
            >
            <Input
                :label="
                    form.kind === 'invoice'
                        ? 'Nomor faktur atau nota'
                        : 'Nomor bukti unik'
                "
                v-model="form.reference"
                required
            />
            <Input
                v-if="form.kind === 'invoice'"
                type="date"
                label="Batas waktu bayar"
                :min="purchase.received_at ?? undefined"
                v-model="form.due_on"
                required
            />
            <Input
                v-else
                type="date"
                label="Tanggal transaksi"
                :min="purchase.received_at ?? undefined"
                v-model="form.posted_on"
                :max="today"
                required
            />
            <Input
                v-if="['payment', 'credit'].includes(form.kind)"
                inputmode="numeric"
                :label="
                    form.kind === 'payment'
                        ? 'Jumlah yang dibayar (Rp)'
                        : 'Uang yang diterima (Rp)'
                "
                v-model="form.amount"
                type="number"
                min="1"
                :max="Math.abs(balance)"
                required
            />
            <Input
                v-if="form.kind === 'payment'"
                label="Nomor kas keluar (jika dari laci)"
                v-model="form.cash_movement_id"
                type="number"
                min="1"
            />
            <template v-if="form.kind === 'return'"
                ><label class="text-base font-medium"
                    >Barang yang dikembalikan<select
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
                    label="Jumlah yang dikembalikan"
                    type="number"
                    min="1"
                    required
            /></template>
            <Input
                v-model="form.note"
                :label="form.kind === 'return' ? 'Alasan retur' : 'Catatan'"
                :required="form.kind === 'return'"
            />
            <label class="min-w-0 text-base"
                >Foto bukti {{ form.kind === 'photo' ? '' : '(opsional)' }} ·
                Maksimal 4 MB<input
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
                <p class="mb-3" v-if="form.kind === 'invoice'">
                    Nilai faktur {{ formatRupiah(purchase.total) }}. Jika
                    langsung dibayar, gunakan tanggal terima sebagai batas waktu
                    bayar.
                </p>
                <p
                    v-if="
                        Number(form.amount) > 0 &&
                        ['payment', 'credit'].includes(form.kind)
                    "
                    class="mb-3 font-semibold"
                >
                    Jumlah {{ formatRupiah(Number(form.amount)) }}
                </p>
                <Button type="submit" :disabled="form.processing">{{
                    form.processing ? 'Menyimpan…' : names[form.kind]
                }}</Button>
            </div>
        </form>
        <details v-if="entries.length">
            <summary
                class="cursor-pointer py-3 font-semibold text-brand hover:underline"
            >
                Riwayat dan bukti ({{ entries.length }})
            </summary>
            <div
                v-for="e in entries"
                :key="e.id"
                class="flex flex-wrap gap-2 border-b border-line py-2 text-base"
            >
                <span
                    >{{ formatJakartaDate(e.posted_on) }} ·
                    {{ names[e.kind] }} · {{ e.reference }}
                    <span v-if="e.kind !== 'photo'"
                        >· {{ formatRupiah(e.amount) }}</span
                    ></span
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
        </details>
    </section>
</template>
