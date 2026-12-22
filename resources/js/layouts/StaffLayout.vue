<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onUnmounted, ref } from 'vue';

import StaffIcon, { type StaffIconName } from '@/components/StaffIcon.vue';
import { useDialog } from '@/composables/useDialog';

const page = usePage();
const user = computed(() => page.props.auth.user);
const preference = 'staff.sidebar.' + user.value?.id;
const compact = ref(false);
try {
    compact.value = localStorage.getItem(preference) === 'compact';
} catch {
    // Penyimpanan browser bisa dinonaktifkan.
}

function toggleSidebar() {
    compact.value = !compact.value;
    try {
        localStorage.setItem(preference, compact.value ? 'compact' : 'full');
    } catch {
        // Menu tetap bisa digunakan tanpa penyimpanan.
    }
}

const sidebarOpen = ref(false);
const drawer = ref<HTMLElement | null>(null);

const desktop = window.matchMedia('(min-width: 64rem)');
function closeDrawer() {
    sidebarOpen.value = false;
}
desktop.addEventListener('change', closeDrawer);
onUnmounted(() => desktop.removeEventListener('change', closeDrawer));
useDialog(sidebarOpen, drawer, closeDrawer);

type NavItem = { icon: StaffIconName; label: string; href: string };
type NavGroup = { title: string; items: NavItem[] };

const navGroups = computed<NavGroup[]>(() => {
    const current = page.props.auth.user;

    if (!current) {
        return [];
    }

    if (current.role === 'owner') {
        return [
            {
                title: 'Operasional',
                items: [
                    { icon: 'overview', label: 'Ringkasan', href: '/admin' },
                    { icon: 'pos', label: 'Kasir', href: '/pos' },
                    {
                        icon: 'kitchen',
                        label: 'Pesanan dapur',
                        href: '/kitchen',
                    },
                    {
                        icon: 'product',
                        label: 'Produk',
                        href: '/admin/catalog/products',
                    },
                    {
                        icon: 'stock',
                        label: 'Persediaan',
                        href: '/admin/stock/ingredients',
                    },
                    {
                        icon: 'sales',
                        label: 'Penjualan',
                        href: '/admin/reports/sales',
                    },
                    {
                        icon: 'sales',
                        label: 'Keuangan',
                        href: '/admin/finance',
                    },
                    { icon: 'shift', label: 'Shift', href: '/admin/shifts' },
                ],
            },
            {
                title: 'Pengaturan',
                items: [
                    { icon: 'staff', label: 'Staf', href: '/admin/staff' },
                    {
                        icon: 'branch',
                        label: 'Cabang',
                        href: '/admin/branches',
                    },
                    { icon: 'list', label: 'Audit', href: '/admin/audit' },
                ],
            },
        ];
    }

    if (current.role === 'cashier') {
        return [
            {
                title: 'Kasir',
                items: [
                    { icon: 'pos', label: 'Kasir', href: '/pos' },
                    { icon: 'list', label: 'Pesanan', href: '/pos/orders' },
                    { icon: 'shift', label: 'Shift', href: '/pos#shift' },
                    {
                        icon: 'transfer',
                        label: 'Terima barang',
                        href: '/pos/purchases',
                    },
                ],
            },
        ];
    }

    return [
        {
            title: 'Dapur',
            items: [
                { icon: 'kitchen', label: 'Pesanan aktif', href: '/kitchen' },
                { icon: 'stock', label: 'Stok bahan', href: '/kitchen/stock' },
                {
                    icon: 'transfer',
                    label: 'Terima barang',
                    href: '/kitchen/purchases',
                },
            ],
        },
    ];
});

const activeHref = computed(() => {
    const path = page.url.split(/[?#]/)[0];
    const matches = navGroups.value
        .flatMap((group) => group.items)
        .filter((item) => {
            if (path === item.href) return true;
            if (item.href === '/admin/stock/ingredients') {
                return /^\/admin\/(stock|purchases|suppliers|reports\/stock)(?:\/|$)/.test(
                    path,
                );
            }
            if (item.href === '/admin/catalog/products')
                return path.startsWith('/admin/catalog/');
            return item.href !== '/admin' && path.startsWith(`${item.href}/`);
        })
        .sort((left, right) => right.href.length - left.href.length);

    return matches[0]?.href ?? null;
});

function isActive(href: string): boolean {
    return activeHref.value === href;
}

function logout(): void {
    router.post('/logout');
}
</script>

<template>
    <div
        class="min-h-screen text-ink lg:flex"
        :class="
            page.component.startsWith('admin/')
                ? 'admin-workspace bg-white'
                : 'bg-canvas'
        "
    >
        <a
            href="#main"
            class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:bg-brand focus:p-3 focus:text-white"
            >Lewati ke konten</a
        >
        <div
            v-if="sidebarOpen"
            class="fixed inset-0 z-30 bg-black/40 lg:hidden"
            @click="closeDrawer"
        />
        <aside
            id="sidebar"
            ref="drawer"
            class="fixed inset-y-0 left-0 z-40 w-72 max-w-[90vw] shrink-0 flex-col bg-forest text-white duration-200 ease-out motion-safe:transition-[width] lg:sticky lg:z-20 lg:flex lg:h-dvh [&_button]:cursor-pointer"
            :class="[
                sidebarOpen ? 'flex' : 'hidden',
                compact ? 'lg:w-20' : 'lg:w-60',
            ]"
            :role="sidebarOpen ? 'dialog' : undefined"
            :aria-modal="sidebarOpen ? 'true' : undefined"
            aria-label="Navigasi utama"
        >
            <div class="flex min-h-20 items-center justify-between px-4">
                <Link
                    href="/"
                    class="ml-2 text-xl font-semibold tracking-tight whitespace-nowrap hover:underline"
                    :class="{ 'lg:hidden': compact }"
                    @click="closeDrawer"
                    >Pizza <span class="text-lime-accent">Fuzta</span></Link
                >
                <button
                    type="button"
                    class="size-12 hover:bg-white/10 lg:hidden"
                    aria-label="Tutup menu"
                    @click="closeDrawer"
                >
                    Tutup
                </button>
                <button
                    type="button"
                    class="hidden size-12 items-center justify-center hover:bg-white/10 lg:flex"
                    aria-controls="staff-menu"
                    :aria-expanded="!compact"
                    :title="compact ? 'Buka sidebar' : 'Ringkas sidebar'"
                    @click="toggleSidebar"
                >
                    <StaffIcon name="panel" />
                </button>
            </div>
            <nav
                id="staff-menu"
                class="flex-1 space-y-7 overflow-y-auto p-4"
                aria-label="Menu"
            >
                <div
                    v-for="group in navGroups"
                    :key="group.title"
                    class="space-y-1"
                >
                    <p
                        class="px-3 pb-2 text-xs font-medium text-white/70"
                        :class="{ 'lg:sr-only': compact }"
                    >
                        {{ group.title }}
                    </p>
                    <Link
                        v-for="item in group.items"
                        :key="item.href"
                        :href="item.href"
                        :aria-current="isActive(item.href) ? 'page' : undefined"
                        class="group flex min-h-12 items-center gap-3.5 px-[15px] text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-white"
                        :class="
                            isActive(item.href)
                                ? 'bg-lime-accent text-forest hover:bg-lime-accent/90'
                                : 'hover:bg-white/10'
                        "
                        @click="closeDrawer"
                    >
                        <StaffIcon :name="item.icon" />
                        <span :class="{ 'lg:sr-only': compact }">{{
                            item.label
                        }}</span>
                        <span
                            v-if="compact"
                            aria-hidden="true"
                            class="pointer-events-none fixed left-[5.25rem] z-50 hidden bg-forest px-3 py-2 text-white lg:group-hover:block lg:group-focus-visible:block"
                            >{{ item.label }}</span
                        >
                    </Link>
                </div>
            </nav>
            <div
                class="mx-4 flex items-center justify-between border-t border-white/20 py-4"
            >
                <span
                    class="truncate pl-3 text-sm"
                    :class="{ 'lg:hidden': compact }"
                    >{{ user?.name }}</span
                >
                <button
                    type="button"
                    title="Keluar"
                    class="flex min-h-12 items-center gap-2 px-[15px] text-sm hover:bg-white/10"
                    @click="logout"
                >
                    <StaffIcon name="logout" /><span
                        :class="{ 'lg:sr-only': compact }"
                        >Keluar</span
                    >
                </button>
            </div>
        </aside>
        <div class="flex min-w-0 flex-1 flex-col">
            <header
                class="sticky top-0 z-20 flex items-center justify-between bg-forest px-4 py-2 text-white lg:hidden"
            >
                <button
                    type="button"
                    class="inline-flex min-h-12 cursor-pointer items-center gap-2 px-2 text-sm hover:bg-white/10"
                    aria-controls="sidebar"
                    :aria-expanded="sidebarOpen"
                    @click="sidebarOpen = true"
                >
                    <StaffIcon name="panel" /> Menu
                </button>
                <span class="font-semibold"
                    >Pizza <span class="text-lime-accent">Fuzta</span></span
                >
            </header>
            <main id="main" class="mx-auto w-full max-w-6xl px-4 py-6">
                <slot />
            </main>
        </div>
    </div>
</template>
