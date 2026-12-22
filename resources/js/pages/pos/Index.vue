<script setup lang="ts">
import { Head, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { computed, ref, onMounted, onUnmounted, watch } from 'vue';
import Button from '@/components/Button.vue';
import EmptyState from '@/components/EmptyState.vue';
import Input from '@/components/Input.vue';
import Money from '@/components/Money.vue';
import PaymentSheet from '@/components/pos/PaymentSheet.vue';
import CloseShiftDialog from '@/components/shifts/CloseShiftDialog.vue';
import ReconcileShiftDialog from '@/components/shifts/ReconcileShiftDialog.vue';
import ShiftGate from '@/components/shifts/ShiftGate.vue';
import ShiftStatusBadge from '@/components/shifts/ShiftStatusBadge.vue';
import ShiftSummary from '@/components/shifts/ShiftSummary.vue';
import ReceiptPreview from '@/components/pos/ReceiptPreview.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import { HttpError, postJson } from '@/lib/http';
import type {
    BranchOpeningStatus,
    BranchOption,
    BranchSummary,
    PosOrder,
} from '@/lib/order';
import { formatRupiah, formatSignedRupiah } from '@/lib/money';
import type { ShiftReminder, ShiftSummaryData, ShiftWindow } from '@/lib/shift';

type PosVariant = {
    id: number;
    name: string;
    price: number;
};

type PosModifier = {
    id: number;
    name: string;
    price_delta: number;
};

type PosModifierGroup = {
    id: number;
    name: string;
    min_select: number;
    max_select: number;
    is_required: boolean;
    modifiers: PosModifier[];
};

type PosProduct = {
    id: number;
    name: string;
    description: string | null;
    category_id: number;
    category_name: string | null;
    base_price: number;
    image_url: string | null;
    variants: PosVariant[];
    modifier_groups: PosModifierGroup[];
};

type PosCategory = {
    id: number;
    name: string;
};

type CartLine = {
    key: string;
    product: PosProduct;
    variant: PosVariant | null;
    modifiers: PosModifier[];
    quantity: number;
    note: string;
};

const props = defineProps<{
    branch: BranchSummary | null;
    branch_schedule: BranchOpeningStatus | null;
    branches: BranchOption[];
    canChooseBranch: boolean;
    categories: PosCategory[];
    products: PosProduct[];
    bestSellers: number[];
    ordersUrl: string;
    shift: ShiftSummaryData | null;
    shift_window: ShiftWindow | null;
    shift_reminder: ShiftReminder | null;
    unreconciled_shift: ShiftSummaryData | null;
    orders_cutoff_at: string | null;
    can_create_orders: boolean;
    stale_unpaid_count: number;
}>();

const page = usePage();

const branchSelect = ref<number | null>(
    props.branch?.id ?? props.branches[0]?.id ?? null,
);
const selectedCategoryId = ref<number | null>(null);
const search = ref('');
const cart = ref<CartLine[]>([]);
const cartOpen = ref(false);
const selectedProduct = ref<PosProduct | null>(null);
const draftVariantId = ref<number | null>(null);
const draftModifierIds = ref<number[]>([]);
const draftQuantity = ref(1);
const draftNote = ref('');
const draftError = ref('');
const channel = ref<'dine_in' | 'takeaway'>('takeaway');
const tableNumber = ref('');
const customerName = ref('');
const orderNote = ref('');
const submittingOrder = ref(false);
const orderError = ref('');
const createdOrder = ref<PosOrder | null>(null);
const paymentOpen = ref(false);
const receiptOpen = ref(false);
const paidOrder = ref<PosOrder | null>(null);
const successMessage = ref('');
const closeShiftOpen = ref(false);

function orderPayload(branchId: number) {
    return {
        branch_id: branchId,
        channel: channel.value,
        table_number:
            channel.value === 'dine_in'
                ? tableNumber.value.trim() || null
                : null,
        customer_name: customerName.value.trim() || null,
        note: orderNote.value.trim() || null,
        items: cart.value.map((line) => ({
            product_id: line.product.id,
            variant_id: line.variant?.id ?? null,
            modifier_ids: line.modifiers.map((modifier) => modifier.id),
            quantity: line.quantity,
            note: line.note || null,
        })),
    };
}

type PendingOrder = ReturnType<typeof orderPayload> & {
    idempotency_key: string;
};

const pendingStorageKey = `pf_pos_order_${page.props.auth.user?.id}_${props.branch?.id}`;

function readPendingOrder(): PendingOrder | null {
    try {
        return JSON.parse(sessionStorage.getItem(pendingStorageKey) ?? 'null');
    } catch {
        return null;
    }
}

const pendingOrder = ref(readPendingOrder());

function setPendingOrder(order: PendingOrder | null): void {
    pendingOrder.value = order;
    try {
        if (order) {
            sessionStorage.setItem(pendingStorageKey, JSON.stringify(order));
        } else {
            sessionStorage.removeItem(pendingStorageKey);
        }
    } catch {
        // Percobaan tetap tersimpan di halaman saat browser memblokir penyimpanan.
    }
}

const online = ref(true);
const draftKey = pendingStorageKey + '_drafts';
type Draft = ReturnType<typeof orderPayload>;
const held = ref<Draft[]>([]);
const storageError = ref('');

function updateConnection(): void {
    online.value = navigator.onLine;
}

function restoreDraft(draft: Draft): boolean {
    try {
        if (
            draft.branch_id !== props.branch?.id ||
            !['dine_in', 'takeaway'].includes(draft.channel)
        )
            throw new Error();
        const lines = draft.items.map((item) => {
            const product = props.products.find(
                (p) => p.id === item.product_id,
            );
            if (
                !product ||
                !Number.isInteger(item.quantity) ||
                item.quantity < 1 ||
                item.quantity > 99
            )
                throw new Error();
            const variant =
                product.variants.find((v) => v.id === item.variant_id) ?? null;
            if (
                (!variant && item.variant_id !== null) ||
                (!variant && product.variants.length)
            )
                throw new Error();
            const options = product.modifier_groups.flatMap(
                (group) => group.modifiers,
            );
            const modifiers = item.modifier_ids.map((id) => {
                const modifier = options.find((option) => option.id === id);
                if (!modifier) throw new Error();
                return modifier;
            });
            return {
                key: newKey(),
                product,
                variant,
                modifiers,
                quantity: item.quantity,
                note: item.note ?? '',
            };
        });
        cart.value = lines;
        channel.value = draft.channel;
        tableNumber.value = draft.table_number ?? '';
        customerName.value = draft.customer_name ?? '';
        orderNote.value = draft.note ?? '';
        return true;
    } catch {
        storageError.value =
            'Menu draf berubah atau tidak tersedia. Periksa katalog sebelum melanjutkan.';
        return false;
    }
}

function holdOrder(): void {
    if (!props.branch || !cart.value.length || pendingOrder.value) return;
    held.value.push(orderPayload(props.branch.id));
    cart.value = [];
    tableNumber.value = customerName.value = orderNote.value = '';
    channel.value = 'takeaway';
    cartOpen.value = false;
    successMessage.value = 'Pesanan ditahan di tab ini.';
}

function resumeOrder(index: number): void {
    if (
        cart.value.length ||
        pendingOrder.value ||
        !restoreDraft(held.value[index])
    )
        return;
    held.value.splice(index, 1);
    successMessage.value =
        'Pesanan dilanjutkan. Periksa harga dan pilihan menu.';
}

onMounted(() => {
    updateConnection();
    window.addEventListener('online', updateConnection);
    window.addEventListener('offline', updateConnection);
    watch(
        () => props.shift?.id,
        (shiftId, previous, onCleanup) => {
            if (previous) {
                cart.value = [];
                held.value = [];
                tableNumber.value = customerName.value = orderNote.value = '';
                channel.value = 'takeaway';
                cartOpen.value = false;
            }
            if (!props.branch) return;
            const branchId = props.branch.id;
            try {
                const raw = sessionStorage.getItem(draftKey);
                if (!shiftId) {
                    sessionStorage.removeItem(draftKey);
                    return;
                }
                if (raw) {
                    const saved = JSON.parse(raw);
                    if (saved.shiftId !== shiftId) {
                        sessionStorage.removeItem(draftKey);
                    } else {
                        if (
                            !Array.isArray(saved.held) ||
                            saved.held.some(
                                (draft: Draft) => !Array.isArray(draft?.items),
                            )
                        )
                            throw new Error();
                        held.value = saved.held;
                        if (
                            saved.active &&
                            !restoreDraft(saved.active) &&
                            Array.isArray(saved.active.items)
                        )
                            held.value.push(saved.active);
                    }
                }
            } catch {
                storageError.value =
                    'Draf tidak dapat dibaca. Jangan muat ulang sebelum pesanan selesai.';
            }
            if (!shiftId) return;
            onCleanup(
                watch(
                    [cart, held, channel, tableNumber, customerName, orderNote],
                    () => {
                        try {
                            if (!cart.value.length && !held.value.length)
                                sessionStorage.removeItem(draftKey);
                            else
                                sessionStorage.setItem(
                                    draftKey,
                                    JSON.stringify({
                                        shiftId,
                                        active: cart.value.length
                                            ? orderPayload(branchId)
                                            : null,
                                        held: held.value,
                                    }),
                                );
                        } catch {
                            storageError.value =
                                'Draf hanya tersedia di halaman ini. Jangan muat ulang.';
                        }
                    },
                    { deep: true },
                ),
            );
        },
        { immediate: true },
    );
});
onUnmounted(() => {
    window.removeEventListener('online', updateConnection);
    window.removeEventListener('offline', updateConnection);
});

const filteredProducts = computed(() => {
    const query = search.value.trim().toLowerCase();

    return props.products.filter((product) => {
        if (
            selectedCategoryId.value === -1
                ? !props.bestSellers.includes(product.id)
                : selectedCategoryId.value !== null &&
                  product.category_id !== selectedCategoryId.value
        ) {
            return false;
        }

        if (query === '') {
            return true;
        }

        return (
            product.name.toLowerCase().includes(query) ||
            (product.description ?? '').toLowerCase().includes(query)
        );
    });
});

const quantities = computed(() => {
    const counts = new Map<number, number>();
    for (const line of cart.value)
        counts.set(
            line.product.id,
            (counts.get(line.product.id) ?? 0) + line.quantity,
        );
    return counts;
});

const cartCount = computed(() =>
    cart.value.reduce((total, line) => total + line.quantity, 0),
);

const cartTotal = computed(() =>
    cart.value.reduce(
        (total, line) => total + lineUnitPrice(line) * line.quantity,
        0,
    ),
);

const draftUnitPrice = computed(() => {
    const product = selectedProduct.value;

    if (!product) {
        return 0;
    }

    const variant = product.variants.find(
        (item) => item.id === draftVariantId.value,
    );

    let price = variant?.price ?? product.base_price;

    for (const modifierId of draftModifierIds.value) {
        for (const group of product.modifier_groups) {
            const modifier = group.modifiers.find(
                (item) => item.id === modifierId,
            );

            if (modifier) {
                price += modifier.price_delta;
                break;
            }
        }
    }

    return price;
});

function newKey(): string {
    if (
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
    ) {
        return crypto.randomUUID();
    }

    return `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

function startingPrice(product: PosProduct): number {
    if (product.variants.length === 0) {
        return product.base_price;
    }

    return Math.min(...product.variants.map((variant) => variant.price));
}

function lineUnitPrice(line: CartLine): number {
    const base = line.variant?.price ?? line.product.base_price;

    return (
        base +
        line.modifiers.reduce(
            (total, modifier) => total + modifier.price_delta,
            0,
        )
    );
}

function lineDescription(line: CartLine): string {
    return [line.variant?.name, ...line.modifiers.map((item) => item.name)]
        .filter((value): value is string => Boolean(value))
        .join(' · ');
}

function addStandardItem(
    product: PosProduct,
    variant: PosVariant | null = null,
): void {
    const existing = cart.value.find(
        (line) =>
            line.product.id === product.id &&
            line.variant?.id === variant?.id &&
            line.modifiers.length === 0 &&
            line.note === '' &&
            line.quantity < 99,
    );

    if (existing) {
        increment(existing);
    } else {
        cart.value.push({
            key: newKey(),
            product,
            variant,
            modifiers: [],
            quantity: 1,
            note: '',
        });
    }
    orderError.value = '';
}

function openProduct(product: PosProduct): void {
    if (product.variants.length === 0 && product.modifier_groups.length === 0) {
        addStandardItem(product);
        return;
    }

    selectedProduct.value = product;
    draftVariantId.value = product.variants[0]?.id ?? null;
    draftModifierIds.value = [];
    draftQuantity.value = 1;
    draftNote.value = '';
    draftError.value = '';
}

function selectedCount(group: PosModifierGroup): number {
    return group.modifiers.filter((modifier) =>
        draftModifierIds.value.includes(modifier.id),
    ).length;
}

function isModifierDisabled(
    group: PosModifierGroup,
    modifier: PosModifier,
): boolean {
    if (draftModifierIds.value.includes(modifier.id)) {
        return false;
    }

    if (group.max_select <= 0) {
        return true;
    }

    return selectedCount(group) >= group.max_select;
}

function toggleModifier(group: PosModifierGroup, modifier: PosModifier): void {
    if (draftModifierIds.value.includes(modifier.id)) {
        draftModifierIds.value = draftModifierIds.value.filter(
            (id) => id !== modifier.id,
        );

        return;
    }

    if (group.max_select <= 0) {
        return;
    }

    if (selectedCount(group) >= group.max_select) {
        if (group.max_select === 1) {
            const groupIds = new Set(group.modifiers.map((item) => item.id));

            draftModifierIds.value = [
                ...draftModifierIds.value.filter((id) => !groupIds.has(id)),
                modifier.id,
            ];
        }

        return;
    }

    draftModifierIds.value = [...draftModifierIds.value, modifier.id];
}

function groupHint(group: PosModifierGroup): string {
    if (group.is_required && group.min_select === group.max_select) {
        return `Wajib pilih ${group.min_select}`;
    }

    if (group.is_required) {
        return `Wajib, ${group.min_select}–${group.max_select}`;
    }

    return `Maks ${group.max_select}`;
}

function validateDraft(): string {
    const product = selectedProduct.value;

    if (!product) {
        return '';
    }

    if (product.variants.length > 0 && draftVariantId.value === null) {
        return 'Pilih varian produk.';
    }

    for (const group of product.modifier_groups) {
        const count = selectedCount(group);

        if (group.is_required && count < group.min_select) {
            return `Pilih minimal ${group.min_select} ${group.name}.`;
        }

        if (count > group.max_select) {
            return `Maksimal ${group.max_select} ${group.name}.`;
        }
    }

    if (draftQuantity.value < 1 || draftQuantity.value > 99) {
        return 'Jumlah harus antara 1 dan 99.';
    }

    return '';
}

function addDraftToCart(): void {
    const product = selectedProduct.value;

    if (!product) {
        return;
    }

    const error = validateDraft();

    if (error !== '') {
        draftError.value = error;

        return;
    }

    const variant =
        product.variants.find((item) => item.id === draftVariantId.value) ??
        null;

    const modifiers = product.modifier_groups
        .flatMap((group) => group.modifiers)
        .filter((modifier) => draftModifierIds.value.includes(modifier.id));

    cart.value.push({
        key: newKey(),
        product,
        variant,
        modifiers,
        quantity: draftQuantity.value,
        note: draftNote.value.trim(),
    });

    selectedProduct.value = null;
    successMessage.value = '';
    orderError.value = '';
}

function increment(line: CartLine): void {
    line.quantity = Math.min(99, line.quantity + 1);
}

function decrement(line: CartLine): void {
    line.quantity = Math.max(1, line.quantity - 1);
}

function removeLine(key: string): void {
    cart.value = cart.value.filter((line) => line.key !== key);
}

function closePayment(): void {
    paymentOpen.value = false;

    if (createdOrder.value) {
        successMessage.value = `Pesanan ${createdOrder.value.order_number} menunggu pembayaran.`;
    }
}

function reopenPayment(): void {
    if (createdOrder.value) {
        paymentOpen.value = true;
    }
}

function onPaid(order: PosOrder): void {
    paymentOpen.value = false;
    createdOrder.value = null;
    paidOrder.value = order;
    successMessage.value = 'Pembayaran berhasil.';
}

function startNewOrder(): void {
    receiptOpen.value = false;
    paidOrder.value = null;
    successMessage.value = '';
    orderError.value = '';
}

async function submitOrder(): Promise<void> {
    if (!online.value || submittingOrder.value || !props.branch) {
        return;
    }

    const recovering = pendingOrder.value !== null;
    if (!recovering && cart.value.length === 0) {
        return;
    }

    if (!recovering && !props.branch.is_active) {
        orderError.value = 'Cabang tidak aktif. Hubungi pemilik.';

        return;
    }

    if (!recovering && !props.can_create_orders) {
        orderError.value = props.branch_schedule?.is_open
            ? 'Shift sudah melewati batas pesanan. Tutup shift.'
            : 'Cabang sedang tutup. Pesanan baru belum bisa dibuat.';

        return;
    }

    submittingOrder.value = true;
    orderError.value = '';
    successMessage.value = '';

    const attempt = pendingOrder.value ?? {
        ...orderPayload(props.branch.id),
        idempotency_key: newKey(),
    };
    setPendingOrder(attempt);

    try {
        const response = await postJson<{ order: PosOrder }>(
            '/pos/orders',
            attempt,
        );

        setPendingOrder(null);
        createdOrder.value = response.order;
        if (
            JSON.stringify(attempt) ===
            JSON.stringify({
                ...orderPayload(props.branch.id),
                idempotency_key: attempt.idempotency_key,
            })
        ) {
            cart.value = [];
            cartOpen.value = false;
            tableNumber.value = '';
            customerName.value = '';
            orderNote.value = '';
        }

        if (response.order.payment_status === 'paid') {
            onPaid(response.order);
        } else {
            paymentOpen.value = true;
            successMessage.value = 'Pesanan dibuat. Selesaikan pembayaran.';
        }
    } catch (error) {
        if (error instanceof HttpError && [409, 422].includes(error.status)) {
            setPendingOrder(null);
        }
        orderError.value =
            error instanceof HttpError
                ? error.firstError()
                : 'Koneksi terputus. Pulihkan pesanan yang sama sebelum membuat pesanan baru.';
    } finally {
        submittingOrder.value = false;
    }
}

function switchBranch(): void {
    if (branchSelect.value === null) {
        return;
    }

    router.get(
        '/pos',
        { branch: branchSelect.value },
        { preserveState: false, preserveScroll: true },
    );
}

const isOpen = computed(() => props.branch_schedule?.is_open ?? false);
usePoll(30_000, { only: ['branch', 'branch_schedule', 'can_create_orders'] });
</script>

<template>
    <Head title="POS" />

    <StaffLayout>
        <div class="space-y-5 pb-24 lg:pb-0">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-ink">POS</h1>
                    <p class="mt-1 text-sm text-muted">
                        <template v-if="props.branch">
                            {{ props.branch.name }} · {{ props.branch.code }}
                            <span
                                :class="isOpen ? 'text-success' : 'text-danger'"
                                class="ml-2 font-semibold"
                            >
                                {{ isOpen ? 'Buka' : 'Tutup' }}
                                <template
                                    v-if="
                                        props.branch_schedule &&
                                        !props.branch_schedule.is_closed_all_day
                                    "
                                >
                                    {{ props.branch_schedule.opens_at }}–{{
                                        props.branch_schedule.closes_at
                                    }}
                                    WIB
                                </template>
                            </span>
                        </template>
                        <template v-else-if="props.canChooseBranch">
                            Pilih cabang untuk mulai menerima pesanan.
                        </template>
                        <template v-else>
                            Akun Anda belum terhubung ke cabang. Hubungi
                            pemilik.
                        </template>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <ShiftStatusBadge v-if="props.shift" :shift="props.shift" />
                    <button
                        v-if="props.shift"
                        type="button"
                        class="inline-flex min-h-12 items-center justify-center rounded-xl border border-line bg-white px-4 text-sm font-semibold text-ink transition hover:bg-canvas"
                        @click="closeShiftOpen = true"
                    >
                        Tutup shift
                    </button>
                    <select
                        v-if="props.canChooseBranch"
                        v-model="branchSelect"
                        class="min-h-12 rounded-xl border border-line bg-white px-3 text-sm font-semibold text-ink"
                        aria-label="Pilih cabang"
                        @change="switchBranch"
                    >
                        <option
                            v-for="branch in props.branches"
                            :key="branch.id"
                            :value="branch.id"
                        >
                            {{ branch.code }} — {{ branch.name }}
                        </option>
                    </select>

                    <Link
                        :href="props.ordersUrl"
                        class="inline-flex min-h-12 items-center justify-center rounded-xl border border-line bg-white px-4 text-sm font-semibold text-ink transition hover:bg-canvas"
                    >
                        Pesanan
                    </Link>
                </div>
            </div>

            <div
                v-if="page.props.flash.success"
                role="status"
                class="rounded-xl border border-success/20 bg-success/10 px-4 py-3 text-sm text-success"
            >
                {{ page.props.flash.success }}
            </div>
            <div
                v-if="page.props.flash.error"
                role="alert"
                class="rounded-xl border border-danger/20 bg-danger/10 px-4 py-3 text-sm text-danger"
            >
                {{ page.props.flash.error }}
            </div>
            <div v-if="page.props.auth.user?.role === 'owner'">
                <Link
                    href="/pos/purchases"
                    class="inline-flex min-h-12 items-center justify-center rounded-xl border border-line bg-white px-4 text-sm font-semibold text-ink transition hover:bg-canvas"
                >
                    Terima barang
                </Link>
            </div>
            <div
                v-if="successMessage"
                role="status"
                class="rounded-xl border border-success/20 bg-success/10 px-4 py-3 text-sm text-success"
            >
                {{ successMessage }}
                <button
                    v-if="paidOrder && !createdOrder"
                    type="button"
                    class="ml-2 inline-flex min-h-11 items-center font-semibold underline underline-offset-2"
                    @click="receiptOpen = true"
                >
                    Lihat struk {{ paidOrder.order_number }}
                </button>
            </div>
            <div
                v-if="orderError"
                role="alert"
                class="rounded-xl border border-danger/20 bg-danger/10 px-4 py-3 text-sm text-danger"
            >
                {{ orderError }}
            </div>
            <div
                v-if="pendingOrder && (!cartOpen || cart.length === 0)"
                :class="cart.length > 0 ? 'lg:hidden' : ''"
                class="rounded-xl border border-warning/20 bg-warning/10 px-4 py-3 text-sm text-ink"
            >
                <p role="status">
                    {{
                        submittingOrder
                            ? 'Sedang memproses pesanan.'
                            : 'Status pesanan belum diketahui.'
                    }}
                </p>
                <Button
                    class="mt-2 enabled:cursor-pointer"
                    :disabled="submittingOrder"
                    @click="submitOrder"
                >
                    {{ submittingOrder ? 'Memulihkan…' : 'Pulihkan pesanan' }}
                </Button>
            </div>

            <div
                v-if="props.branch && !props.branch.is_active"
                class="rounded-xl border border-warning/20 bg-warning/10 px-4 py-3 text-sm text-warning"
            >
                Cabang ini nonaktif. Pesanan baru tidak dapat dibuat.
            </div>
            <div
                v-if="props.branch && props.branch.is_active && !isOpen"
                class="rounded-xl border border-warning/20 bg-warning/10 px-4 py-3 text-sm text-warning"
            >
                {{
                    props.branch_schedule?.is_closed_all_day
                        ? 'Cabang tutup hari ini.'
                        : 'Di luar jam operasional.'
                }}
                Pesanan baru belum bisa dibuat.
            </div>

            <div
                v-if="props.shift_reminder"
                class="rounded-xl border border-warning/20 bg-warning/10 px-4 py-3 text-sm text-warning"
            >
                {{ props.shift_reminder.message }}
            </div>

            <div
                v-if="props.stale_unpaid_count > 0"
                role="status"
                class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-warning/20 bg-warning/10 px-4 py-3 text-sm text-warning"
            >
                <span
                    >{{ props.stale_unpaid_count }} pesanan belum dibayar perlu
                    diselesaikan.</span
                >
                <Link
                    :href="props.ordersUrl"
                    class="inline-flex min-h-12 items-center font-semibold underline"
                    >Lihat pesanan</Link
                >
            </div>

            <ShiftGate
                v-if="!props.shift && !props.unreconciled_shift"
                id="shift"
                :branch="props.branch"
                :window="props.shift_window"
            />

            <ReconcileShiftDialog
                v-if="props.unreconciled_shift && !props.shift"
                :shift="props.unreconciled_shift"
            />

            <details v-if="props.shift" id="shift" class="scroll-mt-20">
                <summary
                    class="min-h-12 cursor-pointer py-3 text-base font-semibold text-brand hover:underline"
                >
                    Rincian shift · Kas seharusnya
                    <Money
                        :value="
                            props.shift.expected_cash ??
                            props.shift.opening_cash
                        "
                    />
                </summary>
                <ShiftSummary :shift="props.shift" />
            </details>

            <div
                v-if="props.shift"
                class="flex flex-wrap items-center gap-2 text-sm"
            >
                <span
                    role="status"
                    :class="online ? 'text-success' : 'text-danger'"
                    >{{
                        online
                            ? 'Online'
                            : 'Offline · Sambungkan internet untuk mengirim pesanan'
                    }}</span
                >
                <span v-if="storageError" role="alert" class="text-danger">{{
                    storageError
                }}</span>
                <Button
                    v-if="cart.length"
                    variant="secondary"
                    :disabled="!!pendingOrder || submittingOrder"
                    @click="holdOrder"
                    >Tahan pesanan</Button
                >
                <Button
                    v-for="(draft, index) in held"
                    :key="index"
                    variant="secondary"
                    :disabled="!!cart.length || !!pendingOrder"
                    @click="resumeOrder(index)"
                    >Lanjutkan #{{ index + 1 }} ·
                    {{
                        draft.table_number ||
                        draft.customer_name ||
                        draft.items.length + ' menu'
                    }}</Button
                >
                <span v-if="held.length" class="text-muted"
                    >Draf hanya di tab dan shift ini. Tahan keranjang aktif
                    untuk beralih.</span
                >
            </div>
            <div
                v-if="props.shift && props.products.length > 0"
                class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between"
            >
                <div class="flex gap-2 overflow-x-auto pb-1">
                    <button
                        type="button"
                        class="min-h-12 shrink-0 rounded-xl px-4 text-sm font-semibold transition"
                        :class="
                            selectedCategoryId === null
                                ? 'bg-brand text-white'
                                : 'border border-line bg-white text-muted hover:text-ink'
                        "
                        :aria-pressed="selectedCategoryId === null"
                        @click="selectedCategoryId = null"
                    >
                        Semua
                    </button>
                    <button
                        v-if="bestSellers.length"
                        type="button"
                        class="min-h-12 shrink-0 rounded-xl px-4 text-sm font-semibold"
                        :class="
                            selectedCategoryId === -1
                                ? 'bg-brand text-white'
                                : 'border border-line bg-white text-muted'
                        "
                        :aria-pressed="selectedCategoryId === -1"
                        @click="selectedCategoryId = -1"
                    >
                        Terlaris
                    </button>
                    <button
                        v-for="category in props.categories"
                        :key="category.id"
                        type="button"
                        class="min-h-12 shrink-0 rounded-xl px-4 text-sm font-semibold transition"
                        :class="
                            selectedCategoryId === category.id
                                ? 'bg-brand text-white'
                                : 'border border-line bg-white text-muted hover:text-ink'
                        "
                        :aria-pressed="selectedCategoryId === category.id"
                        @click="selectedCategoryId = category.id"
                    >
                        {{ category.name }}
                    </button>
                </div>

                <div class="w-full lg:max-w-xs">
                    <Input
                        v-model="search"
                        type="search"
                        label="Cari menu"
                        placeholder="Nama atau deskripsi…"
                    />
                </div>
            </div>

            <div
                v-if="props.shift"
                class="grid gap-5 lg:grid-cols-[1fr_360px] lg:items-start"
            >
                <section class="min-w-0">
                    <EmptyState
                        v-if="props.products.length === 0"
                        title="Belum ada menu tersedia"
                        description="Produk aktif yang tersedia di cabang ini akan muncul di sini. Atur katalog terlebih dahulu."
                    >
                        <Link
                            v-if="page.props.auth.user?.role === 'owner'"
                            href="/admin/catalog/products"
                            class="inline-flex min-h-12 items-center justify-center rounded-xl bg-brand px-5 text-sm font-semibold text-white"
                        >
                            Buka katalog
                        </Link>
                    </EmptyState>

                    <EmptyState
                        v-else-if="filteredProducts.length === 0"
                        title="Menu tidak ditemukan"
                        description="Coba kata kunci atau kategori lain."
                        ><Button
                            variant="secondary"
                            @click="
                                search = '';
                                selectedCategoryId = null;
                            "
                            >Tampilkan semua menu</Button
                        ></EmptyState
                    >

                    <div
                        v-else
                        class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4"
                    >
                        <article
                            v-for="product in filteredProducts"
                            :key="product.id"
                            class="flex min-w-0 flex-col rounded-2xl border border-line bg-white"
                        >
                            <button
                                type="button"
                                class="flex flex-1 flex-col rounded-2xl p-3 text-left transition hover:bg-canvas"
                                :aria-label="
                                    product.variants.length ||
                                    product.modifier_groups.length
                                        ? `Kustomisasi ${product.name}`
                                        : `Tambah ${product.name} · ${formatRupiah(product.base_price)}`
                                "
                                @click="openProduct(product)"
                            >
                                <img
                                    v-if="product.image_url"
                                    :src="product.image_url"
                                    alt=""
                                    loading="lazy"
                                    class="mb-2 h-20 w-full rounded-lg object-cover"
                                />
                                <span
                                    v-else
                                    class="mb-2 flex h-20 w-full items-center justify-center rounded-lg bg-canvas text-[11px] text-muted"
                                >
                                    Tanpa foto
                                </span>
                                <span class="text-base font-semibold text-ink">
                                    {{ product.name }}
                                </span>
                                <span class="mt-0.5 text-xs text-muted">
                                    {{
                                        product.category_name ??
                                        'Tanpa kategori'
                                    }}
                                </span>
                                <span
                                    v-if="quantities.has(product.id)"
                                    class="mt-1 text-sm font-semibold text-brand"
                                    >{{ quantities.get(product.id) }} di
                                    keranjang</span
                                >
                                <span
                                    class="mt-auto pt-3 text-base font-bold text-brand"
                                >
                                    <span
                                        v-if="product.variants.length > 0"
                                        class="block text-[10px] font-medium tracking-wide text-muted uppercase"
                                    >
                                        Mulai dari
                                    </span>
                                    <Money :value="startingPrice(product)" />
                                </span>
                            </button>
                            <div
                                v-if="
                                    product.variants.length &&
                                    !product.modifier_groups.some(
                                        (group) =>
                                            group.is_required &&
                                            group.min_select > 0,
                                    )
                                "
                                class="grid gap-1 px-2 pb-2"
                            >
                                <button
                                    v-for="variant in product.variants"
                                    :key="variant.id"
                                    type="button"
                                    class="flex min-h-12 flex-wrap items-center justify-between gap-x-1 rounded-lg border border-line px-2 py-1 text-left text-base font-semibold hover:bg-canvas"
                                    :aria-label="`Tambah ${variant.name} untuk ${product.name} · ${formatRupiah(variant.price)}`"
                                    @click="addStandardItem(product, variant)"
                                >
                                    <span>{{ variant.name }}</span>
                                    <Money :value="variant.price" />
                                </button>
                            </div>
                        </article>
                    </div>
                </section>

                <aside
                    class="fixed inset-x-0 bottom-0 z-40 max-h-[88vh] overflow-y-auto rounded-t-2xl border border-line bg-white p-4 shadow-2xl transition-transform duration-200 lg:sticky lg:top-20 lg:z-0 lg:max-h-[calc(100vh-6rem)] lg:translate-y-0 lg:rounded-2xl lg:border lg:shadow-sm"
                    :class="
                        cartOpen
                            ? 'visible translate-y-0'
                            : 'invisible translate-y-full lg:visible lg:translate-y-0'
                    "
                    aria-label="Keranjang pesanan"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-lg font-bold text-ink">
                            Pesanan
                            <span class="text-sm font-medium text-muted">
                                ({{ cartCount }})
                            </span>
                        </h2>
                        <button
                            type="button"
                            class="min-h-12 rounded-xl px-3 text-sm font-semibold text-muted hover:bg-canvas lg:hidden"
                            @click="cartOpen = false"
                        >
                            Tutup
                        </button>
                    </div>

                    <div
                        v-if="createdOrder"
                        class="mt-3 rounded-xl border border-warning/20 bg-warning/10 p-3 text-sm text-warning"
                    >
                        <p class="font-semibold">
                            Pesanan {{ createdOrder.order_number }} belum
                            dibayar.
                        </p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <Button @click="reopenPayment">
                                Bayar sekarang
                            </Button>
                            <Link
                                :href="props.ordersUrl"
                                class="inline-flex min-h-12 items-center justify-center rounded-xl border border-warning/30 bg-white px-4 text-sm font-semibold text-warning"
                            >
                                Lihat pesanan
                            </Link>
                        </div>
                    </div>

                    <div v-if="cart.length === 0" class="mt-4">
                        <EmptyState
                            title="Keranjang kosong"
                            description="Pilih menu untuk mulai membuat pesanan."
                        />
                    </div>

                    <div v-else class="mt-3 divide-y divide-line">
                        <div v-for="line in cart" :key="line.key" class="py-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-semibold text-ink">
                                        {{ line.product.name }}
                                    </p>
                                    <p
                                        v-if="lineDescription(line)"
                                        class="text-xs text-muted"
                                    >
                                        {{ lineDescription(line) }}
                                    </p>
                                    <p
                                        v-if="line.note"
                                        class="text-xs text-muted italic"
                                    >
                                        {{ line.note }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="min-h-12 shrink-0 rounded-lg px-2 text-xs font-semibold text-danger hover:bg-danger/10"
                                    @click="removeLine(line.key)"
                                >
                                    Hapus
                                </button>
                            </div>

                            <div
                                class="mt-2 flex items-center justify-between gap-2"
                            >
                                <div class="flex items-center gap-1">
                                    <button
                                        type="button"
                                        class="h-12 w-12 rounded-lg border border-line text-lg font-semibold text-ink disabled:opacity-40"
                                        :disabled="line.quantity <= 1"
                                        aria-label="Kurangi jumlah"
                                        @click="decrement(line)"
                                    >
                                        −
                                    </button>
                                    <span
                                        class="w-8 text-center text-sm font-semibold"
                                    >
                                        {{ line.quantity }}
                                    </span>
                                    <button
                                        type="button"
                                        class="h-12 w-12 rounded-lg border border-line text-lg font-semibold text-ink disabled:opacity-40"
                                        :disabled="line.quantity >= 99"
                                        aria-label="Tambah jumlah"
                                        @click="increment(line)"
                                    >
                                        +
                                    </button>
                                </div>
                                <p class="text-sm font-semibold text-ink">
                                    <Money
                                        :value="
                                            lineUnitPrice(line) * line.quantity
                                        "
                                    />
                                </p>
                            </div>
                        </div>
                    </div>

                    <div v-if="cart.length > 0" class="mt-4 space-y-3">
                        <div>
                            <span
                                class="mb-1.5 block text-sm font-medium text-ink"
                            >
                                Tipe pesanan
                            </span>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    class="min-h-12 rounded-xl border px-3 text-sm font-semibold transition"
                                    :class="
                                        channel === 'dine_in'
                                            ? 'border-brand bg-brand text-white'
                                            : 'border-line bg-white text-ink'
                                    "
                                    :aria-pressed="channel === 'dine_in'"
                                    @click="channel = 'dine_in'"
                                >
                                    Dine-in
                                </button>
                                <button
                                    type="button"
                                    class="min-h-12 rounded-xl border px-3 text-sm font-semibold transition"
                                    :class="
                                        channel === 'takeaway'
                                            ? 'border-brand bg-brand text-white'
                                            : 'border-line bg-white text-ink'
                                    "
                                    :aria-pressed="channel === 'takeaway'"
                                    @click="channel = 'takeaway'"
                                >
                                    Takeaway
                                </button>
                            </div>
                        </div>

                        <Input
                            v-if="channel === 'dine_in'"
                            v-model="tableNumber"
                            label="Nomor meja (opsional)"
                            placeholder="Contoh: A-12"
                        />

                        <details>
                            <summary
                                class="min-h-11 cursor-pointer py-2 text-sm font-semibold text-ink"
                            >
                                Data pelanggan dan catatan
                            </summary>
                            <Input
                                v-model="customerName"
                                label="Nama pelanggan (opsional)"
                                placeholder="Nama pelanggan"
                            />

                            <label class="block">
                                <span
                                    class="mb-1.5 block text-sm font-medium text-ink"
                                >
                                    Catatan pesanan (opsional)
                                </span>
                                <textarea
                                    v-model="orderNote"
                                    rows="2"
                                    class="w-full rounded-xl border border-line bg-white px-3.5 py-3 text-base text-ink outline-none placeholder:text-muted/70 focus:border-brand focus:ring-2 focus:ring-brand/20"
                                    placeholder="Contoh: tanpa saus"
                                />
                            </label>
                        </details>

                        <div
                            class="flex items-center justify-between border-t border-line pt-3"
                        >
                            <span class="text-sm font-semibold text-ink">
                                Total
                            </span>
                            <span class="text-xl font-bold text-ink">
                                <Money :value="cartTotal" />
                            </span>
                        </div>
                        <p class="text-xs text-muted">
                            Periksa jumlah dan pilihan menu sebelum membayar.
                        </p>

                        <div
                            v-if="orderError"
                            class="rounded-xl border border-danger/20 bg-danger/10 px-3 py-2 text-sm text-danger"
                        >
                            {{ orderError }}
                        </div>

                        <p
                            v-if="pendingOrder"
                            role="status"
                            class="text-sm text-ink"
                        >
                            {{
                                submittingOrder
                                    ? 'Sedang memproses pesanan.'
                                    : 'Status pesanan belum diketahui.'
                            }}
                        </p>
                        <Button
                            class="w-full enabled:cursor-pointer"
                            :disabled="
                                !online ||
                                submittingOrder ||
                                (!pendingOrder &&
                                    (cart.length === 0 ||
                                        !props.can_create_orders))
                            "
                            @click="submitOrder"
                        >
                            {{
                                submittingOrder
                                    ? 'Memproses…'
                                    : pendingOrder
                                      ? 'Pulihkan pesanan'
                                      : 'Bayar'
                            }}
                            <template v-if="!pendingOrder && !submittingOrder">
                                · <Money :value="cartTotal" />
                            </template>
                        </Button>
                    </div>
                </aside>
            </div>
        </div>

        <div
            v-if="props.shift && (cartCount > 0 || createdOrder)"
            class="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white p-3 lg:hidden"
        >
            <button
                type="button"
                class="flex min-h-12 w-full items-center justify-between gap-3 rounded-xl bg-brand px-4 text-sm font-semibold text-white"
                @click="cartOpen = true"
            >
                <span>
                    {{
                        createdOrder && cartCount === 0
                            ? 'Pesanan belum dibayar'
                            : `Lihat pesanan · ${cartCount} item`
                    }}
                </span>
                <span class="flex items-center gap-2">
                    <Money
                        :value="
                            createdOrder && cartCount === 0
                                ? createdOrder.total
                                : cartTotal
                        "
                    />
                    <span aria-hidden="true">›</span>
                </span>
            </button>
        </div>

        <div
            v-if="cartOpen"
            class="fixed inset-0 z-30 bg-black/40 lg:hidden"
            @click="cartOpen = false"
        />

        <Teleport to="body">
            <div
                v-if="selectedProduct"
                class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-4 sm:items-center"
                role="dialog"
                aria-modal="true"
                :aria-label="`Atur ${selectedProduct.name}`"
                @click.self="selectedProduct = null"
            >
                <div
                    class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white shadow-xl"
                >
                    <div
                        class="sticky top-0 flex items-start justify-between gap-3 border-b border-line bg-white px-5 py-4"
                    >
                        <div>
                            <h2 class="text-lg font-bold text-ink">
                                {{ selectedProduct.name }}
                            </h2>
                            <p
                                v-if="selectedProduct.description"
                                class="mt-0.5 text-sm text-muted"
                            >
                                {{ selectedProduct.description }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="min-h-12 rounded-xl px-3 text-sm font-semibold text-muted hover:bg-canvas"
                            @click="selectedProduct = null"
                        >
                            Tutup
                        </button>
                    </div>

                    <div class="space-y-5 px-5 py-4">
                        <section v-if="selectedProduct.variants.length > 0">
                            <h3 class="text-sm font-semibold text-ink">
                                Pilih ukuran
                            </h3>
                            <div class="mt-2 grid grid-cols-2 gap-2">
                                <button
                                    v-for="variant in selectedProduct.variants"
                                    :key="variant.id"
                                    type="button"
                                    class="flex min-h-12 items-center justify-between gap-2 rounded-xl border px-3 text-sm font-semibold transition"
                                    :class="
                                        draftVariantId === variant.id
                                            ? 'border-brand bg-brand/5 text-brand'
                                            : 'border-line bg-white text-ink'
                                    "
                                    :aria-pressed="
                                        draftVariantId === variant.id
                                    "
                                    @click="draftVariantId = variant.id"
                                >
                                    <span>{{ variant.name }}</span>
                                    <Money :value="variant.price" />
                                </button>
                            </div>
                        </section>

                        <section
                            v-for="group in selectedProduct.modifier_groups"
                            :key="group.id"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="text-sm font-semibold text-ink">
                                    {{ group.name }}
                                </h3>
                                <span class="text-xs text-muted">
                                    {{ groupHint(group) }}
                                </span>
                            </div>

                            <div class="mt-2 space-y-2">
                                <label
                                    v-for="modifier in group.modifiers"
                                    :key="modifier.id"
                                    class="flex min-h-12 items-center justify-between gap-3 rounded-xl border px-3 text-sm"
                                    :class="
                                        draftModifierIds.includes(modifier.id)
                                            ? 'border-brand bg-brand/5'
                                            : 'border-line bg-white'
                                    "
                                >
                                    <span class="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            class="h-4 w-4 rounded border-line text-brand focus:ring-brand"
                                            :checked="
                                                draftModifierIds.includes(
                                                    modifier.id,
                                                )
                                            "
                                            :disabled="
                                                isModifierDisabled(
                                                    group,
                                                    modifier,
                                                )
                                            "
                                            @change="
                                                toggleModifier(group, modifier)
                                            "
                                        />
                                        <span class="font-medium text-ink">
                                            {{ modifier.name }}
                                        </span>
                                    </span>
                                    <span
                                        v-if="modifier.price_delta !== 0"
                                        class="text-xs font-semibold text-muted"
                                    >
                                        {{
                                            formatSignedRupiah(
                                                modifier.price_delta,
                                            )
                                        }}
                                    </span>
                                </label>

                                <p
                                    v-if="group.modifiers.length === 0"
                                    class="text-sm text-danger"
                                >
                                    Belum ada pilihan modifier aktif.
                                </p>
                            </div>
                        </section>

                        <label class="block">
                            <span
                                class="mb-1.5 block text-sm font-medium text-ink"
                            >
                                Catatan item (opsional)
                            </span>
                            <textarea
                                v-model="draftNote"
                                rows="2"
                                class="w-full rounded-xl border border-line bg-white px-3.5 py-3 text-base text-ink outline-none placeholder:text-muted/70 focus:border-brand focus:ring-2 focus:ring-brand/20"
                                placeholder="Contoh: tanpa bawang"
                            />
                        </label>

                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-medium text-ink">
                                Jumlah
                            </span>
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    class="h-11 w-11 rounded-xl border border-line text-lg font-semibold text-ink disabled:opacity-40"
                                    :disabled="draftQuantity <= 1"
                                    aria-label="Kurangi jumlah"
                                    @click="
                                        draftQuantity = Math.max(
                                            1,
                                            draftQuantity - 1,
                                        )
                                    "
                                >
                                    −
                                </button>
                                <span
                                    class="w-10 text-center text-base font-semibold"
                                >
                                    {{ draftQuantity }}
                                </span>
                                <button
                                    type="button"
                                    class="h-11 w-11 rounded-xl border border-line text-lg font-semibold text-ink disabled:opacity-40"
                                    :disabled="draftQuantity >= 99"
                                    aria-label="Tambah jumlah"
                                    @click="
                                        draftQuantity = Math.min(
                                            99,
                                            draftQuantity + 1,
                                        )
                                    "
                                >
                                    +
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="draftError"
                            class="rounded-xl border border-danger/20 bg-danger/10 px-3 py-2 text-sm text-danger"
                        >
                            {{ draftError }}
                        </div>
                    </div>

                    <div
                        class="sticky bottom-0 border-t border-line bg-white px-5 py-4"
                    >
                        <Button class="w-full" @click="addDraftToCart">
                            Tambah ·
                            <Money :value="draftUnitPrice * draftQuantity" />
                        </Button>
                    </div>
                </div>
            </div>
        </Teleport>

        <PaymentSheet
            :open="paymentOpen"
            :order="createdOrder"
            @close="closePayment"
            @paid="onPaid"
        />

        <ReceiptPreview
            :open="receiptOpen"
            :order="paidOrder"
            allow-new-order
            @close="receiptOpen = false"
            @new-order="startNewOrder"
        />

        <CloseShiftDialog
            :open="closeShiftOpen"
            :shift="props.shift"
            @close="closeShiftOpen = false"
        />
    </StaffLayout>
</template>
