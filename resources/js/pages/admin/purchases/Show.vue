<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PurchaseFinance, {
    type Entry,
} from '@/components/purchasing/PurchaseFinance.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import { formatDateTime } from '@/lib/datetime';
import { formatJakartaDate as formatDate } from '@/lib/date';
import { formatRupiah } from '@/lib/money';

type PurchaseItemRow = {
    id: number;
    ingredient_name: string | null;
    unit_code: string | null;
    quantity: number;
    unit_price: number;
    line_total: number;
};

type PurchaseDetail = {
    branch_id: number;
    id: number;
    received_at: string | null;
    reference: string | null;
    total: number;
    supplier_name: string | null;
    branch_name: string | null;
    recorded_by: string | null;
    created_at: string | null;
    items: PurchaseItemRow[];
};

const props = defineProps<{
    purchase: PurchaseDetail;
    today: string;
    entries: Entry[];
}>();
</script>

<template>
    <Head :title="`Pembelian #${props.purchase.id}`" />

    <StaffLayout>
        <div class="mx-auto max-w-4xl space-y-5 wrap-anywhere">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-ink">
                        Pembelian #{{ props.purchase.id }}
                    </h1>
                    <p class="mt-1 text-base text-muted">
                        {{ purchase.supplier_name }} ·
                        {{ purchase.branch_name }}
                    </p>
                </div>
                <Link
                    :href="'/admin/purchases?branch=' + purchase.branch_id"
                    class="inline-flex min-h-12 items-center rounded-xl border border-line bg-white px-4 text-base font-semibold text-ink transition hover:bg-canvas"
                >
                    Kembali
                </Link>
            </div>

            <section class="rounded-2xl border border-line bg-white p-4 sm:p-6">
                <h2 class="text-xl font-semibold">
                    Total pembelian {{ formatRupiah(purchase.total) }}
                </h2>
                <p class="mt-1 text-muted">
                    Diterima {{ formatDate(purchase.received_at) }}
                    <span v-if="purchase.reference"
                        >· Nota {{ purchase.reference }}</span
                    >
                </p>
                <details>
                    <summary
                        class="cursor-pointer py-3 font-semibold text-brand hover:underline"
                    >
                        Lihat bahan yang dibeli ({{ purchase.items.length }})
                    </summary>
                    <div
                        v-for="item in purchase.items"
                        :key="item.id"
                        class="flex flex-wrap items-center justify-between gap-2 border-t border-line py-3"
                    >
                        <div>
                            <strong>{{ item.ingredient_name }}</strong>
                            <p>
                                {{ item.quantity }} {{ item.unit_code }} ×
                                {{ formatRupiah(item.unit_price) }}
                            </p>
                        </div>
                        <strong>{{ formatRupiah(item.line_total) }}</strong>
                    </div>
                    <p class="text-muted">
                        Dicatat oleh {{ purchase.recorded_by }} ·
                        {{ formatDateTime(purchase.created_at) }}
                    </p>
                </details>
            </section>
            <PurchaseFinance
                :key="purchase.id"
                :purchase="purchase"
                :entries="entries"
                :today="today"
            />
        </div>
    </StaffLayout>
</template>
