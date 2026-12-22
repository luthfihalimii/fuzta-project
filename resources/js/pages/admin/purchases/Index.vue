<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import Badge from '@/components/Badge.vue';
import EmptyState from '@/components/EmptyState.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import { formatJakartaDate as formatDate } from '@/lib/date';
import { formatRupiah } from '@/lib/money';
import type { BranchOption, BranchSummary } from '@/lib/order';

type PurchaseRow = {
    id: number;
    received_at: string | null;
    reference: string | null;
    supplier_name: string | null;
    branch_name: string | null;
    total: number;
    recorded_by: string | null;
};

const props = defineProps<{
    branch: BranchSummary | null;
    branches: BranchOption[];
    purchases: PurchaseRow[];
}>();

const page = usePage();
const branchSelect = ref<number | null>(props.branch?.id ?? null);

function changeBranch(): void {
    if (branchSelect.value === null) {
        return;
    }

    router.get(
        '/admin/purchases',
        { branch: branchSelect.value },
        { preserveState: false, preserveScroll: true, replace: true },
    );
}
</script>

<template>
    <Head title="Pembelian" />

    <StaffLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-ink">Pembelian</h1>
                    <p class="mt-1 text-base text-muted">
                        Riwayat penerimaan barang dari pemasok.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link
                        :href="
                            branchSelect
                                ? '/admin/purchases/create?branch=' +
                                  branchSelect
                                : '/admin/purchases/create'
                        "
                        class="inline-flex min-h-12 items-center rounded-xl bg-brand px-4 text-base font-semibold text-white transition hover:bg-brand/90"
                    >
                        Terima barang
                    </Link>
                    <Link
                        href="/admin/approvals"
                        class="inline-flex min-h-12 items-center rounded-xl border border-line bg-white px-4 font-semibold hover:bg-canvas"
                        >Persetujuan</Link
                    >
                </div>
            </div>
            <details>
                <summary
                    class="min-h-12 cursor-pointer py-3 font-semibold text-brand hover:underline"
                >
                    Pemasok, harga dan pesanan pembelian
                </summary>
                <div class="flex flex-wrap gap-2">
                    <Link
                        v-for="action in [
                            { href: '/admin/suppliers', label: 'Pemasok' },
                            {
                                href: '/admin/purchases/prices',
                                label: 'Riwayat harga',
                            },
                            {
                                href: '/admin/purchase-orders',
                                label: 'Pesanan pembelian',
                            },
                        ]"
                        :key="action.href"
                        :href="action.href"
                        class="inline-flex min-h-12 items-center rounded-xl border border-line bg-white px-4 text-base font-semibold text-ink transition hover:bg-canvas"
                    >
                        {{ action.label }}
                    </Link>
                </div>
            </details>

            <div
                v-if="page.props.flash.success"
                class="rounded-xl border border-success/20 bg-success/10 px-4 py-3 text-base text-success"
            >
                {{ page.props.flash.success }}
            </div>
            <div
                v-if="page.props.flash.error"
                class="rounded-xl border border-danger/20 bg-danger/10 px-4 py-3 text-base text-danger"
            >
                {{ page.props.flash.error }}
            </div>

            <div
                v-if="props.branches.length > 0"
                class="flex flex-wrap items-center gap-3"
            >
                <label
                    for="purchase-branch"
                    class="text-base font-medium text-ink"
                >
                    Cabang
                </label>
                <select
                    id="purchase-branch"
                    v-model="branchSelect"
                    class="min-h-12 max-w-full rounded-xl border border-line bg-white px-3 text-base font-semibold text-ink outline-none focus:border-brand focus:ring-2 focus:ring-brand/20"
                    @change="changeBranch"
                >
                    <option
                        v-for="option in props.branches"
                        :key="option.id"
                        :value="option.id"
                    >
                        {{ option.code }} — {{ option.name }}
                    </option>
                </select>
            </div>

            <section class="rounded-2xl border border-line bg-white">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-4"
                >
                    <h2 class="font-semibold text-ink">Riwayat pembelian</h2>
                    <Badge tone="info"
                        >{{ props.purchases.length }} penerimaan</Badge
                    >
                </div>

                <div v-if="props.purchases.length === 0" class="p-5">
                    <EmptyState
                        title="Belum ada pembelian"
                        description="Catat penerimaan barang pertama lewat tombol Terima barang."
                    />
                </div>

                <ul v-else class="divide-y divide-line wrap-anywhere">
                    <li v-for="purchase in purchases" :key="purchase.id">
                        <Link
                            :href="'/admin/purchases/' + purchase.id"
                            class="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-canvas"
                        >
                            <div>
                                <strong
                                    >{{ purchase.supplier_name }} ·
                                    {{
                                        formatDate(purchase.received_at)
                                    }}</strong
                                >
                                <p>
                                    {{
                                        purchase.reference ||
                                        'Pembelian #' + purchase.id
                                    }}
                                </p>
                                <p class="text-muted">
                                    {{ purchase.branch_name }} ·
                                    {{ purchase.recorded_by }}
                                </p>
                            </div>
                            <div>
                                <strong>{{
                                    formatRupiah(purchase.total)
                                }}</strong>
                                <p class="font-semibold text-brand underline">
                                    Lihat pembayaran
                                </p>
                            </div>
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </StaffLayout>
</template>
