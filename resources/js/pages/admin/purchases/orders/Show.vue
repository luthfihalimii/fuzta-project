<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import { formatRupiah } from '@/lib/money';

type OrderItem = {
    id: number;
    ingredient: string;
    unit: string;
    quantity: number;
    received_quantity: number;
    unit_price: number;
};

const props = defineProps<{
    order: {
        id: number;
        branch: string;
        supplier: string;
        total: number;
        status: string;
        approved_date: string | null;
        can_approve: boolean;
        can_receive: boolean;
        can_cancel: boolean;
        cancel_reason: string | null;
        items: OrderItem[];
        receipts: {
            id: number;
            reference: string | null;
            date: string;
            total: number;
        }[];
    };
    today: string;
}>();

const page = usePage();
const url = `/admin/purchase-orders/${props.order.id}`;
const confirmation = ref<'approve' | 'cancel' | null>(null);
const decision = useForm({ reason: '' });
const receipt = useForm({
    received_at: props.today,
    reference: '',
    idempotency_key: crypto.randomUUID(),
    items: props.order.items.map((item) => ({
        purchase_order_item_id: item.id,
        quantity: 0,
        batch_code: '',
        expires_on: '',
    })),
});
const field =
    'mt-1 min-h-12 w-full rounded-xl border border-line bg-white px-3 text-sm text-ink';
const button =
    'inline-flex min-h-12 cursor-pointer items-center rounded-xl px-4 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-50';

function submitDecision(reason: string) {
    if (confirmation.value === null) return;
    const action = confirmation.value;
    confirmation.value = null;
    decision.reason = reason;
    decision.post(`${url}/${action}`, { preserveScroll: true });
}

function submitReceipt() {
    receipt
        .transform((data) => ({
            ...data,
            items: data.items.filter((item) => item.quantity > 0),
        }))
        .post(`${url}/receive`, {
            preserveScroll: true,
            onSuccess: () => {
                receipt.reset('items', 'reference');
                receipt.idempotency_key = crypto.randomUUID();
            },
        });
}
</script>

<template>
    <Head :title="`PO #${order.id}`" />
    <StaffLayout>
        <div class="space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-ink">
                        PO #{{ order.id }}
                    </h1>
                    <p class="mt-1 text-sm text-muted">
                        {{ order.supplier }} · {{ order.branch }}
                    </p>
                </div>
                <Link
                    href="/admin/purchase-orders"
                    :class="button"
                    class="border border-line bg-white hover:bg-canvas"
                    >Daftar PO</Link
                >
            </div>

            <p
                v-if="page.props.flash.success"
                role="status"
                class="rounded-xl border border-success/20 bg-success/10 px-4 py-3 text-sm text-success"
            >
                {{ page.props.flash.success }}
            </p>
            <section
                class="rounded-2xl border border-line bg-white p-5"
                aria-labelledby="po-status"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="po-status" class="font-semibold text-ink">
                            {{ order.status }}
                        </h2>
                        <p class="text-sm text-muted">
                            Total PO {{ formatRupiah(order.total) }}
                        </p>
                    </div>
                    <div
                        v-if="order.can_approve || order.can_cancel"
                        class="flex flex-wrap gap-2"
                    >
                        <button
                            v-if="order.can_approve"
                            type="button"
                            :class="button"
                            class="bg-brand text-white hover:bg-brand/90"
                            :disabled="
                                decision.processing || receipt.processing
                            "
                            @click="confirmation = 'approve'"
                        >
                            Setujui PO
                        </button>
                        <button
                            v-if="order.can_cancel"
                            type="button"
                            :class="button"
                            class="border border-line text-danger hover:bg-danger/10"
                            :disabled="
                                decision.processing || receipt.processing
                            "
                            @click="confirmation = 'cancel'"
                        >
                            Batalkan sisa PO
                        </button>
                    </div>
                </div>
                <p v-if="order.cancel_reason" class="mt-2 text-sm text-muted">
                    Alasan pembatalan · {{ order.cancel_reason }}
                </p>
                <ul
                    v-if="decision.hasErrors"
                    class="mt-2 text-sm text-danger"
                    role="alert"
                >
                    <li v-for="(error, key) in decision.errors" :key="key">
                        {{ error }}
                    </li>
                </ul>
                <ul class="mt-4 divide-y divide-line border-t border-line">
                    <li
                        v-for="item in order.items"
                        :key="item.id"
                        class="flex flex-wrap items-start justify-between gap-2 py-3 text-sm"
                    >
                        <div>
                            <p class="font-semibold">{{ item.ingredient }}</p>
                            <p class="text-muted">
                                {{ formatRupiah(item.unit_price) }} per
                                {{ item.unit }}
                            </p>
                        </div>
                        <p class="text-muted">
                            Diterima {{ item.received_quantity }} dari
                            {{ item.quantity }} {{ item.unit }}
                        </p>
                    </li>
                </ul>
            </section>

            <form
                v-if="order.can_receive"
                class="space-y-4 rounded-2xl border border-line bg-white p-5"
                @submit.prevent="submitReceipt"
            >
                <h2 class="font-semibold text-ink">Terima barang</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="text-sm font-medium"
                        >Tanggal penerimaan (WIB)
                        <input
                            v-model="receipt.received_at"
                            type="date"
                            required
                            :min="order.approved_date ?? undefined"
                            :max="today"
                            :class="field"
                        />
                    </label>
                    <label class="text-sm font-medium"
                        >Nomor nota (opsional)
                        <input
                            v-model="receipt.reference"
                            type="text"
                            maxlength="100"
                            :class="field"
                        />
                    </label>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <template
                        v-for="(item, index) in order.items"
                        :key="item.id"
                    >
                        <label
                            v-if="item.received_quantity < item.quantity"
                            class="text-sm font-medium"
                        >
                            {{ item.ingredient }} ({{ item.unit }})
                            <span class="font-normal text-muted"
                                >· sisa
                                {{
                                    item.quantity - item.received_quantity
                                }}</span
                            >
                            <input
                                v-model.number="receipt.items[index].quantity"
                                type="number"
                                min="0"
                                :max="item.quantity - item.received_quantity"
                                :class="field"
                            />
                        </label>
                        <details
                            v-if="item.received_quantity < item.quantity"
                            :open="
                                receipt.hasErrors &&
                                receipt.items[index].quantity > 0
                            "
                        >
                            <summary
                                class="min-h-12 cursor-pointer py-3 font-semibold text-brand hover:underline"
                            >
                                Nomor batch dan kedaluwarsa
                                {{
                                    receipt.items[index].batch_code ||
                                    receipt.items[index].expires_on
                                        ? '· ' +
                                          (receipt.items[index].batch_code ||
                                              'Belum lengkap')
                                        : '(opsional)'
                                }}
                            </summary>
                            <div class="grid grid-cols-1 gap-3 xl:grid-cols-2">
                                <label
                                    >Nomor batch<input
                                        v-model="
                                            receipt.items[index].batch_code
                                        "
                                        :class="field"
                                /></label>
                                <label
                                    >Kedaluwarsa<input
                                        v-model="
                                            receipt.items[index].expires_on
                                        "
                                        type="date"
                                        :class="field"
                                /></label>
                            </div>
                        </details>
                    </template>
                </div>
                <ul
                    v-if="receipt.hasErrors"
                    class="text-sm text-danger"
                    role="alert"
                >
                    <li v-for="(error, key) in receipt.errors" :key="key">
                        {{ error }}
                    </li>
                </ul>
                <button
                    type="submit"
                    :class="button"
                    class="bg-brand text-white hover:bg-brand/90"
                    :disabled="
                        receipt.processing ||
                        decision.processing ||
                        !receipt.items.some((item) => item.quantity > 0)
                    "
                >
                    {{ receipt.processing ? 'Mencatat…' : 'Catat penerimaan' }}
                </button>
            </form>

            <section
                class="rounded-2xl border border-line bg-white p-5"
                aria-labelledby="po-receipts"
            >
                <h2 id="po-receipts" class="font-semibold text-ink">
                    Dokumen penerimaan
                </h2>
                <p
                    v-if="!order.receipts.length"
                    class="mt-2 text-sm text-muted"
                >
                    Belum ada barang diterima.
                </p>
                <ul v-else class="mt-2 divide-y divide-line">
                    <li
                        v-for="item in order.receipts"
                        :key="item.id"
                        class="flex flex-wrap items-center justify-between gap-2 text-sm"
                    >
                        <Link
                            :href="`/admin/purchases/${item.id}`"
                            class="inline-flex min-h-11 items-center font-semibold text-brand underline-offset-2 hover:underline"
                            >{{
                                item.reference || `Penerimaan #${item.id}`
                            }}</Link
                        >
                        <p class="text-muted">
                            {{ item.date }} · {{ formatRupiah(item.total) }}
                        </p>
                    </li>
                </ul>
            </section>
        </div>
        <ConfirmDialog
            :open="confirmation !== null"
            :title="
                confirmation === 'cancel' ? 'Batalkan sisa PO' : 'Setujui PO'
            "
            :message="
                confirmation === 'cancel'
                    ? 'Barang yang sudah diterima tetap tercatat.'
                    : 'Setelah disetujui, penerimaan barang dapat dicatat.'
            "
            :confirm-label="
                confirmation === 'cancel' ? 'Batalkan sisa' : 'Setujui'
            "
            :danger="confirmation === 'cancel'"
            :reason-required="confirmation === 'cancel'"
            @confirm="submitDecision"
            @cancel="confirmation = null"
        />
    </StaffLayout>
</template>
