<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import Badge from '@/components/Badge.vue';
import Button from '@/components/Button.vue';
import EmptyState from '@/components/EmptyState.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import { formatDateTime } from '@/lib/datetime';
import { formatRupiah } from '@/lib/money';

type Approval = {
    id: number;
    status: 'pending' | 'approved' | 'rejected';
    branch: string;
    requester: string;
    decider: string | null;
    created_at: string | null;
    decided_at: string | null;
    decision_reason: string | null;
    result_id: number | null;
    details:
        | {
              supplier: string;
              arrival: string;
              reference: string | null;
              lines: {
                  batch_code?: string;
                  expires_on?: string;
                  ingredient: string;
                  unit: string;
                  quantity: number;
                  unit_price: number;
              }[];
              total: number;
          }
        | {
              ingredient: string;
              unit: string;
              movement: string;
              quantity: number;
              reason: string;
          };
};

defineProps<{
    approvals: {
        data: Approval[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();

const page = usePage();
const rejecting = ref<number | null>(null);
const busy = ref<number | null>(null);
const reason = ref('');
const error = ref('');
const failedId = ref<number | null>(null);
const statuses = {
    pending: { text: 'Menunggu persetujuan', tone: 'warning' },
    approved: { text: 'Disetujui', tone: 'success' },
    rejected: { text: 'Ditolak', tone: 'danger' },
} as const;

function decide(id: number, decision: 'approve' | 'reject'): void {
    if (busy.value !== null) return;

    error.value = '';
    failedId.value = null;
    busy.value = id;
    router.post(
        `/admin/approvals/${id}/${decision}`,
        decision === 'reject' ? { reason: reason.value } : {},
        {
            preserveScroll: true,
            onSuccess: () => {
                rejecting.value = null;
                reason.value = '';
            },
            onError: (errors) => {
                failedId.value = id;
                error.value =
                    Object.values(errors)[0] ?? 'Pengajuan gagal diproses.';
            },
            onFinish: () => {
                busy.value = null;
            },
        },
    );
}

function showReject(id: number): void {
    rejecting.value = id;
    reason.value = '';
    error.value = '';
}
</script>

<template>
    <Head title="Persetujuan pembelian dan stok" />

    <StaffLayout>
        <div class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-bold text-ink">
                    Persetujuan pembelian dan stok
                </h1>
                <Link
                    href="/admin/purchases"
                    class="inline-flex min-h-12 items-center rounded-xl border border-line px-4 text-sm font-semibold text-ink hover:bg-canvas"
                    >Pembelian</Link
                >
            </div>

            <p
                v-if="page.props.flash.success"
                role="status"
                class="text-sm text-success"
            >
                {{ page.props.flash.success }}
            </p>
            <p
                v-if="page.props.flash.error"
                role="alert"
                class="text-sm text-danger"
            >
                {{ page.props.flash.error }}
            </p>
            <EmptyState
                v-if="approvals.data.length === 0"
                title="Belum ada pengajuan"
                description="Permintaan penerimaan langsung dan pergerakan stok manual akan muncul di sini."
            />

            <article
                v-for="approval in approvals.data"
                :key="approval.id"
                class="space-y-4 rounded-2xl border border-line bg-white p-5"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold text-ink">
                        {{
                            'supplier' in approval.details
                                ? 'Penerimaan langsung'
                                : approval.details.movement
                        }}
                        #{{ approval.id }}
                    </h2>
                    <Badge :tone="statuses[approval.status].tone">
                        {{ statuses[approval.status].text }}
                    </Badge>
                </div>
                <p class="text-sm text-muted">
                    {{ approval.branch }} · {{ approval.requester }} ·
                    {{ formatDateTime(approval.created_at) }}
                </p>

                <div
                    v-if="'supplier' in approval.details"
                    class="space-y-2 text-sm text-ink"
                >
                    <p>
                        {{ approval.details.supplier }} ·
                        {{ approval.details.arrival }}
                        <template v-if="approval.details.reference">
                            · {{ approval.details.reference }}
                        </template>
                    </p>
                    <ul class="space-y-1">
                        <li
                            v-for="line in approval.details.lines"
                            :key="line.ingredient"
                        >
                            {{ line.ingredient }}, {{ line.quantity }}
                            {{ line.unit }} ×
                            {{ formatRupiah(line.unit_price) }}
                            <span v-if="line.batch_code">
                                · Batch {{ line.batch_code }} · Kedaluwarsa
                                {{ line.expires_on }}</span
                            >
                        </li>
                    </ul>
                    <p class="font-semibold">
                        Total {{ formatRupiah(approval.details.total) }}
                    </p>
                </div>
                <div v-else class="space-y-2 text-sm text-ink">
                    <p>
                        {{ approval.details.ingredient }},
                        {{ approval.details.quantity }}
                        {{ approval.details.unit }}
                    </p>
                    <p>{{ approval.details.reason }}</p>
                </div>

                <p
                    v-if="failedId === approval.id && error"
                    role="alert"
                    class="text-sm text-danger"
                >
                    {{ error }}
                </p>
                <div
                    v-if="approval.status === 'pending'"
                    class="flex flex-wrap gap-2"
                >
                    <Button
                        type="button"
                        :disabled="busy !== null"
                        @click="decide(approval.id, 'approve')"
                    >
                        {{ busy === approval.id ? 'Memproses…' : 'Setujui' }}
                    </Button>
                    <Button
                        type="button"
                        variant="secondary"
                        :disabled="busy !== null"
                        @click="showReject(approval.id)"
                    >
                        Tolak
                    </Button>
                </div>
                <form
                    v-if="
                        approval.status === 'pending' &&
                        rejecting === approval.id
                    "
                    class="flex flex-wrap items-end gap-2"
                    @submit.prevent="decide(approval.id, 'reject')"
                >
                    <label class="grid flex-1 gap-1 text-sm text-ink">
                        Alasan penolakan
                        <input
                            v-model="reason"
                            required
                            maxlength="500"
                            class="min-h-12 rounded-xl border border-line px-3 focus:border-brand"
                        />
                    </label>
                    <Button type="submit" :disabled="busy !== null"
                        >Konfirmasi penolakan</Button
                    >
                    <Button
                        type="button"
                        variant="secondary"
                        :disabled="busy !== null"
                        @click="rejecting = null"
                        >Batal</Button
                    >
                </form>

                <div
                    v-if="approval.decider"
                    class="space-y-1 text-sm text-muted"
                >
                    <p>
                        {{ approval.decider }} ·
                        {{ formatDateTime(approval.decided_at) }}
                    </p>
                    <p v-if="approval.decision_reason">
                        {{ approval.decision_reason }}
                    </p>
                    <Link
                        v-if="
                            approval.result_id && 'supplier' in approval.details
                        "
                        :href="`/admin/purchases/${approval.result_id}`"
                        class="font-semibold text-brand underline"
                        >Lihat penerimaan</Link
                    >
                    <p v-else-if="approval.result_id">
                        Mutasi #{{ approval.result_id }}
                    </p>
                </div>
            </article>

            <nav
                v-if="approvals.prev_page_url || approvals.next_page_url"
                aria-label="Halaman pengajuan"
                class="flex gap-3"
            >
                <Link
                    v-if="approvals.prev_page_url"
                    :href="approvals.prev_page_url"
                    class="text-sm font-semibold text-brand"
                    >Sebelumnya</Link
                >
                <Link
                    v-if="approvals.next_page_url"
                    :href="approvals.next_page_url"
                    class="text-sm font-semibold text-brand"
                    >Berikutnya</Link
                >
            </nav>
        </div>
    </StaffLayout>
</template>
