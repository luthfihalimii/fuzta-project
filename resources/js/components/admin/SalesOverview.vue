<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import StaffIcon from '@/components/StaffIcon.vue';
import { formatRupiah } from '@/lib/money';

type Day = { date: string; gross_sales: number; order_count: number };
export type SalesOverviewProps = {
    branches: { id: number; code: string; name: string }[];
    branch: number | null;
    trend: Day[];
    top_product: { product_name: string; quantity: number } | null;
};
const props = defineProps<SalesOverviewProps>();
const period = ref(7);
const pending = ref(false);
const error = ref(false);
const selected = ref<Day | null>(null);
const today = computed(() => props.trend[props.trend.length - 1]);
const detail = computed(() => selected.value ?? today.value);
const days = computed(() => props.trend.slice(-period.value));
const peak = computed(() =>
    Math.max(...days.value.map((day) => day.gross_sales)),
);
const total = computed(() =>
    days.value.reduce((sum, day) => sum + day.gross_sales, 0),
);
const dateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    timeZone: 'Asia/Jakarta',
});
function label(day: Day) {
    return dateFormat.format(new Date(day.date));
}
function changeBranch(event: Event) {
    const select = event.target as HTMLSelectElement;
    pending.value = true;
    error.value = false;
    router.get('/admin', select.value ? { branch: select.value } : {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onSuccess: () => {
            selected.value = null;
        },
        onError: () => {
            error.value = true;
        },
        onFinish: () => {
            pending.value = false;
            select.value = String(props.branch ?? '');
        },
    });
}
</script>

<template>
    <section class="mt-8" aria-labelledby="sales-title" :aria-busy="pending">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="sales-title" class="text-xl font-medium">
                Penjualan hari ini
                <span
                    class="ml-2 text-sm font-normal tracking-normal text-muted"
                    >{{ label(today) }} WIB</span
                >
            </h2>
            <select
                aria-label="Cabang penjualan"
                class="min-h-11 w-full max-w-full border border-line bg-white px-3 text-sm sm:w-auto"
                :value="branch ?? ''"
                :disabled="pending"
                @change="changeBranch"
            >
                <option value="">Semua cabang</option>
                <option
                    v-for="option in branches"
                    :key="option.id"
                    :value="option.id"
                >
                    {{ option.code }} · {{ option.name }}
                </option>
            </select>
        </div>
        <p v-if="error" role="alert" class="mt-2 text-danger">
            Data cabang gagal dimuat. Pilih kembali cabang.
        </p>
        <div
            class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-[1.3fr_1fr_1.2fr]"
            :class="{ 'opacity-60': pending }"
        >
            <div class="col-span-2 bg-forest p-5 text-white sm:col-span-1">
                <div class="flex items-center justify-between text-sm">
                    Omzet termasuk ongkir
                    <StaffIcon name="sales" class="text-lime-accent" />
                </div>
                <p
                    class="mt-4 text-3xl font-medium tracking-tight wrap-anywhere tabular-nums"
                >
                    {{ formatRupiah(today.gross_sales) }}
                </p>
            </div>
            <div class="border border-line p-4 sm:p-5">
                <div
                    class="flex items-center justify-between gap-2 text-sm text-muted"
                >
                    Pesanan lunas <StaffIcon name="list" />
                </div>
                <p class="mt-4 text-3xl font-medium tabular-nums">
                    {{ today.order_count }}
                </p>
            </div>
            <div class="border border-line p-4 sm:p-5">
                <div
                    class="flex items-center justify-between gap-2 text-sm text-muted"
                >
                    Produk terlaris <StaffIcon name="product" />
                </div>
                <p
                    v-if="top_product"
                    class="mt-3 text-xl font-medium wrap-anywhere"
                >
                    {{ top_product.product_name }}
                    <span class="block text-sm font-normal text-muted"
                        >{{ top_product.quantity }} terjual</span
                    >
                </p>
                <p v-else class="mt-4 text-sm text-muted">
                    Belum ada produk terjual
                </p>
            </div>
        </div>
        <div class="mt-5 grid gap-5 xl:grid-cols-[2fr_1fr]">
            <div class="min-w-0 border border-line p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-lg font-medium">Tren omzet</h3>
                    <select
                        aria-label="Periode grafik"
                        v-model="period"
                        class="min-h-11 border border-line bg-white px-3 text-sm"
                        @change="selected = null"
                    >
                        <option
                            v-for="count in [7, 14, 30]"
                            :key="count"
                            :value="count"
                        >
                            {{ count }} hari terakhir
                        </option>
                    </select>
                </div>
                <div
                    class="mt-2 flex flex-wrap items-baseline justify-between gap-x-3 text-sm text-muted"
                >
                    <span>{{ label(days[0]) }} sampai {{ label(today) }}</span>
                    <strong
                        class="text-base font-medium text-forest tabular-nums"
                        >{{ formatRupiah(total) }}</strong
                    >
                </div>
                <div v-if="days.some((day) => day.order_count)" class="mt-4">
                    <div class="overflow-x-auto" dir="rtl">
                        <div
                            dir="ltr"
                            class="flex h-40 items-stretch"
                            :class="
                                period === 30
                                    ? 'min-w-[840px] sm:min-w-[540px]'
                                    : period === 14
                                      ? 'min-w-[392px]'
                                      : 'sm:pt-6'
                            "
                        >
                            <button
                                v-for="day in days"
                                :key="day.date"
                                type="button"
                                class="group flex min-w-0 flex-1 flex-col items-center justify-end gap-2 text-xs text-muted focus-visible:-outline-offset-2"
                                :aria-label="
                                    label(day) +
                                    ', ' +
                                    formatRupiah(day.gross_sales) +
                                    ', ' +
                                    day.order_count +
                                    ' pesanan'
                                "
                                :aria-pressed="detail.date === day.date"
                                @click="selected = day"
                                @focus="selected = day"
                                @mouseenter="selected = day"
                            >
                                <span
                                    class="relative flex w-full flex-1 items-end justify-center border-b border-line"
                                >
                                    <span
                                        class="relative w-3/5 max-w-10 bg-forest group-aria-pressed:bg-lime-accent group-aria-pressed:shadow-[inset_0_2px_var(--color-brand)]"
                                        :style="{
                                            height:
                                                (peak
                                                    ? (day.gross_sales / peak) *
                                                      100
                                                    : 0) + '%',
                                        }"
                                    >
                                        <span
                                            v-if="
                                                period === 7 &&
                                                formatRupiah(peak).length <= 12
                                            "
                                            class="absolute bottom-full left-1/2 hidden w-20 -translate-x-1/2 truncate pb-1 text-[11px] md:block"
                                            >{{
                                                formatRupiah(day.gross_sales)
                                            }}</span
                                        >
                                    </span>
                                </span>
                                <span
                                    class="group-aria-pressed:font-bold group-aria-pressed:text-forest"
                                    >{{ Number(day.date.slice(-2)) }}</span
                                >
                            </button>
                        </div>
                    </div>
                    <p class="mt-3 text-sm tabular-nums">
                        {{ label(detail) }} ·
                        {{ formatRupiah(detail.gross_sales) }} ·
                        {{ detail.order_count }} pesanan
                    </p>
                </div>
                <p
                    v-else
                    class="my-6 border-y border-line py-8 text-center text-sm text-muted"
                >
                    Belum ada pesanan lunas selama {{ period }} hari terakhir.
                </p>
                <Link
                    class="mt-3 inline-flex min-h-11 items-center gap-2 text-sm font-medium text-brand hover:underline"
                    :href="
                        '/admin/reports/sales?from=' +
                        days[0].date +
                        '&to=' +
                        today.date +
                        (branch ? '&branch=' + branch : '')
                    "
                    >Lihat laporan periode ini <StaffIcon name="arrow"
                /></Link>
            </div>
            <slot />
        </div>
    </section>
</template>
