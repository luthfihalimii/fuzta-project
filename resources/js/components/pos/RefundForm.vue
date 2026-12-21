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
const saving = ref(false);
const error = ref('');

async function submit(): Promise<void> {
    if (saving.value) return;

    saving.value = true;
    error.value = '';
    try {
        await postJson(`/admin/orders/${props.orderId}/refunds`, {
            amount: Number(amount.value),
            qris_amount:
                props.qrisRemaining === null ? null : Number(qris.value),
            reference: reference.value,
            reason: reason.value,
            refunded_at: refundedAt.value || null,
        });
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
        <div class="text-sm text-muted">
            Catat dana yang sudah dikembalikan di luar laci POS. Dana yang masih
            bisa dikembalikan
            <Money :value="remaining" class="font-semibold text-ink" />.
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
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
                <p class="text-sm">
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
        </div>
        <p v-if="error" role="alert" class="text-sm text-danger">{{ error }}</p>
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
