<script setup lang="ts">
import { ref } from 'vue';
import Button from '@/components/Button.vue';
import Input from '@/components/Input.vue';
import Money from '@/components/Money.vue';
import { HttpError, postJson } from '@/lib/http';

const props = defineProps<{
    orderId: number;
    remaining: number;
    qrisRemaining: number | null;
}>();
const emit = defineEmits<{ recorded: []; cancel: [] }>();

const amount = ref('');
const qris = ref('');
const reference = ref('');
const reason = ref('');
const refundedAt = ref('');
const proof = ref<HTMLInputElement>();
const saving = ref(false);
const error = ref('');

async function submit(): Promise<void> {
    if (saving.value) return;

    saving.value = true;
    error.value = '';
    try {
        const data = new FormData();
        data.set('amount', String(amount.value));
        if (props.qrisRemaining !== null)
            data.set('qris_amount', String(qris.value));
        data.set('reference', reference.value);
        data.set('reason', reason.value);
        if (refundedAt.value) data.set('refunded_at', refundedAt.value);
        const file = proof.value?.files?.[0];
        if (file) data.set('proof', file);
        const result = await postJson<{ refund_id: number }>(
            `/admin/orders/${props.orderId}/refunds`,
            data,
        );
        if (!result.refund_id) throw new Error();
        emit('recorded');
    } catch (failure) {
        error.value =
            failure instanceof HttpError
                ? failure.firstError()
                : 'Pencatatan belum terkonfirmasi. Coba lagi dengan referensi yang sama.';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <form class="space-y-3 border-t border-line pt-4" @submit.prevent="submit">
        <div class="text-base text-muted">
            Catat setelah uang dikembalikan di luar laci kasir. Tombol ini hanya
            menyimpan catatan. Sisa yang bisa dikembalikan
            <Money :value="remaining" class="font-semibold text-ink" />.
        </div>
        <div
            class="grid grid-cols-1 gap-3 sm:grid-cols-2 [&_label]:min-w-0 [&_label>span]:text-base"
        >
            <Input
                v-model="amount"
                label="Nominal refund (Rp)"
                type="number"
                min="1"
                :max="remaining"
                required
            />
            <div v-if="qrisRemaining !== null">
                <Input
                    v-model="qris"
                    label="Bagian QRIS dari refund (Rp)"
                    type="number"
                    min="0"
                    :max="qrisRemaining"
                    required
                />
                <p class="text-base">
                    Sisa QRIS <Money :value="qrisRemaining" /> · Sisa tunai
                    <Money :value="remaining - qrisRemaining" />
                </p>
            </div>
            <Input
                v-model="reference"
                label="Referensi bukti refund"
                maxlength="120"
                required
            />
            <Input
                v-model="reason"
                label="Alasan refund"
                maxlength="500"
                required
            />
            <Input
                v-model="refundedAt"
                label="Waktu refund (WIB, opsional)"
                type="datetime-local"
            />
            <label class="font-medium"
                >Foto bukti (opsional)
                <input
                    type="file"
                    ref="proof"
                    accept="image/jpeg,image/png,image/webp"
                    class="mt-2 block min-h-12 w-full cursor-pointer"
                />
                <span class="text-muted"
                    >JPG, PNG atau WebP hingga 4 MB. Tutupi nomor rekening dan
                    data pribadi.</span
                >
            </label>
        </div>
        <p v-if="error" role="alert" class="text-base text-danger">
            {{ error }}
        </p>
        <p
            v-if="Number(amount) > 0 && Number(amount) <= remaining"
            class="font-semibold"
        >
            Pengembalian <Money :value="Number(amount)" />
        </p>
        <div class="flex flex-wrap gap-2">
            <Button
                type="submit"
                class="enabled:cursor-pointer"
                :disabled="saving"
                >{{ saving ? 'Mencatat…' : 'Simpan catatan refund' }}</Button
            >
            <Button
                type="button"
                variant="secondary"
                class="enabled:cursor-pointer"
                :disabled="saving"
                @click="emit('cancel')"
                >Batal</Button
            >
        </div>
    </form>
</template>
