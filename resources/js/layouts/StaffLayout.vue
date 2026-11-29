<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useDialog } from '@/composables/useDialog';

const page = usePage();
const user = computed(() => page.props.auth.user);
const sidebarOpen = ref(false);
const drawer = ref<HTMLElement | null>(null);

useDialog(sidebarOpen, drawer, () => {
    sidebarOpen.value = false;
});

type NavItem = { label: string; href: string };
type NavGroup = { title: string; items: NavItem[] };

const navGroups = computed<NavGroup[]>(() => {
    const current = page.props.auth.user;

    if (!current) {
        return [];
    }

    if (current.role === 'owner') {
        return [
            {
                title: 'Utama',
                items: [
                    { label: 'Dashboard', href: '/admin' },
                    { label: 'POS', href: '/pos' },
                    { label: 'Dapur', href: '/kitchen' },
                ],
            },
            {
                title: 'Operasional',
                items: [
                    { label: 'Katalog', href: '/admin/catalog/products' },
                    {
                        label: 'Kategori',
                        href: '/admin/catalog/categories',
                    },
                    { label: 'Stok', href: '/admin/stock/ingredients' },
                    { label: 'Resep', href: '/admin/stock/recipes' },
                    {
                        label: 'Pembelian',
                        href: '/admin/purchases',
                    },
                    { label: 'Supplier', href: '/admin/suppliers' },
                    { label: 'Shift', href: '/admin/shifts' },
                ],
            },
            {
                title: 'Laporan',
                items: [
                    {
                        label: 'Penjualan',
                        href: '/admin/reports/sales',
                    },
                    { label: 'Stok', href: '/admin/reports/stock' },
                    { label: 'Audit', href: '/admin/audit' },
                ],
            },
            {
                title: 'Pengaturan',
                items: [
                    { label: 'Staf', href: '/admin/staff' },
                    { label: 'Cabang', href: '/admin/branches' },
                ],
            },
        ];
    }

    if (current.role === 'cashier') {
        return [
            {
                title: 'Kasir',
                items: [
                    { label: 'POS', href: '/pos' },
                    { label: 'Pesanan', href: '/pos/orders' },
                    {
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
                { label: 'Dapur', href: '/kitchen' },
                { label: 'Stok', href: '/kitchen/stock' },
                {
                    label: 'Terima barang',
                    href: '/kitchen/purchases',
                },
            ],
        },
    ];
});

const activeHref = computed(() => {
    const matches = navGroups.value
        .flatMap((group) => group.items)
        .filter(
            (item) =>
                page.url === item.href || page.url.startsWith(`${item.href}/`),
        )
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
    <div class="min-h-screen bg-canvas text-ink lg:flex">
        <a
            href="#main"
            class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-xl focus:bg-brand focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white"
        >
            Lewati ke konten
        </a>

        <div
            v-if="sidebarOpen"
            class="fixed inset-0 z-30 bg-black/40 lg:hidden"
            @click="sidebarOpen = false"
        />

        <aside
            id="sidebar"
            ref="drawer"
            class="fixed inset-y-0 left-0 z-40 flex w-72 flex-col border-r border-line bg-white transition-transform lg:static lg:z-auto lg:w-64 lg:translate-x-0"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
            :role="sidebarOpen ? 'dialog' : undefined"
            :aria-modal="sidebarOpen ? 'true' : undefined"
            aria-label="Navigasi utama"
        >
            <div
                class="flex min-h-16 items-center justify-between border-b border-line px-5"
            >
                <Link
                    href="/"
                    class="inline-flex min-h-12 items-center text-lg font-bold text-brand"
                    @click="sidebarOpen = false"
                >
                    Pizza Fruzta
                </Link>
                <button
                    type="button"
                    class="inline-flex min-h-12 min-w-12 items-center justify-center rounded-xl px-3 text-sm font-semibold text-muted hover:bg-canvas hover:text-ink lg:hidden"
                    aria-label="Tutup menu"
                    @click="sidebarOpen = false"
                >
                    Tutup
                </button>
            </div>

            <nav
                class="flex-1 space-y-5 overflow-y-auto px-3 py-5"
                aria-label="Menu"
            >
                <div v-for="group in navGroups" :key="group.title">
                    <p
                        class="px-3 pb-1 text-xs font-semibold tracking-wide text-muted uppercase"
                    >
                        {{ group.title }}
                    </p>
                    <Link
                        v-for="item in group.items"
                        :key="item.href"
                        :href="item.href"
                        :aria-current="isActive(item.href) ? 'page' : undefined"
                        class="flex min-h-12 items-center rounded-xl px-3 text-sm font-semibold transition"
                        :class="
                            isActive(item.href)
                                ? 'bg-brand text-white'
                                : 'text-muted hover:bg-canvas hover:text-ink'
                        "
                        @click="sidebarOpen = false"
                    >
                        {{ item.label }}
                    </Link>
                </div>
            </nav>

            <div
                class="flex items-center justify-between gap-2 border-t border-line px-4 py-3"
            >
                <span class="truncate text-sm text-muted">
                    {{ user?.name }}
                </span>
                <button
                    type="button"
                    class="min-h-12 shrink-0 rounded-xl px-3 text-sm font-semibold text-muted transition hover:bg-canvas hover:text-ink"
                    @click="logout"
                >
                    Keluar
                </button>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header
                class="sticky top-0 z-20 flex items-center justify-between border-b border-line bg-white px-4 py-2 lg:hidden"
            >
                <button
                    type="button"
                    class="inline-flex min-h-12 min-w-12 items-center justify-center rounded-xl border border-line px-4 text-sm font-semibold text-ink"
                    aria-controls="sidebar"
                    :aria-expanded="sidebarOpen"
                    @click="sidebarOpen = true"
                >
                    Menu
                </button>
                <span class="text-sm font-semibold text-ink">
                    Pizza Fruzta
                </span>
            </header>

            <main id="main" class="mx-auto w-full max-w-6xl px-4 py-6">
                <slot />
            </main>
        </div>
    </div>
</template>
