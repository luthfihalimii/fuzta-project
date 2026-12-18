<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import OrderModeBar from '@/components/layout/OrderModeBar.vue'
import { useAuthStore } from '@/stores/auth'
import { useCartStore } from '@/stores/cart'
import { useOrderStore } from '@/stores/order'
import type { RouteLocationRaw } from 'vue-router'
import logo from '@/assets/logo-fuzta.png'

const auth = useAuthStore()
const cart = useCartStore()
const orderStore = useOrderStore()
const route = useRoute()
const router = useRouter()

const badgeText = computed(() => (cart.totalQuantity > 99 ? '99+' : String(cart.totalQuantity)))
const cartLabel = computed(() => `Pesanan, ${cart.totalQuantity} item`)
const nameInitial = computed(() => auth.user?.name?.trim().charAt(0).toUpperCase() ?? '')

interface NavLink {
  label: string
  to: RouteLocationRaw
  /** Disorot sebagai tab aktif saat rutenya persis cocok. */
  highlight: boolean
}

/**
 * Tab navigasi. "Lacak pesanan" muncul bila ada pesanan terakhir di sesi ini
 * (pembeli tamu, diingat di perangkat) atau bila sudah login (riwayat pesanan).
 */
const navLinks = computed<NavLink[]>(() => {
  const links: NavLink[] = [
    { label: 'Beranda', to: { name: 'home' }, highlight: true },
    { label: 'Menu', to: { name: 'menu' }, highlight: true },
    { label: 'Tentang kami', to: { name: 'about' }, highlight: true },
    { label: 'Cara pesan', to: { name: 'home', hash: '#cara-pesan' }, highlight: false },
  ]
  if (auth.isAuthenticated) {
    links.push({ label: 'Pesanan saya', to: { name: 'orders' }, highlight: true })
  } else if (orderStore.lastToken) {
    links.push({
      label: 'Lacak pesanan',
      to: { name: 'order-status', params: { token: orderStore.lastToken } },
      highlight: true,
    })
  }
  return links
})

/** Cabang & cara ambil dipilih di sini saat orang memilih menu. Di checkout ada di dalam halaman. */
const showModeBar = computed(() => route.name === 'home' || route.name === 'menu')

async function handleLogout(): Promise<void> {
  auth.logout()
  await router.push({ name: 'home' })
}
</script>

<template>
  <!-- Strip gelap di paling atas (ikut tergulung): info singkat + akun, seperti referensi. -->
  <div class="bg-emerald-950 text-[11px] font-semibold text-white/80 sm:text-xs">
    <div class="container-page flex h-9 items-center justify-between gap-4">
      <p class="hidden truncate sm:block">
        Pizza halal bersertifikat <span class="mx-1.5 text-amber-300" aria-hidden="true">•</span> Dipanggang saat dipesan
      </p>

      <div class="ml-auto flex items-center gap-1">
        <!-- Sudah masuk: pintasan ke profil + keluar (alamat ada di profil) -->
        <template v-if="auth.isAuthenticated">
          <RouterLink
            :to="{ name: 'profile' }"
            class="flex max-w-[12rem] items-center gap-2 rounded-full py-1 pl-1 pr-3 transition hover:bg-white/10 hover:text-white"
            :title="auth.user?.phone"
            aria-label="Profil saya"
          >
            <span class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-amber-400 text-[10px] font-extrabold text-emerald-950" aria-hidden="true">
              {{ nameInitial }}
            </span>
            <span class="truncate">{{ auth.user?.name }}</span>
          </RouterLink>
          <span class="h-3 w-px bg-white/25" aria-hidden="true" />
          <button type="button" class="rounded-full px-3 py-1 transition hover:bg-white/10 hover:text-white" @click="handleLogout">
            Keluar
          </button>
        </template>

        <!-- Tamu: hanya satu tautan kecil. Daftar ditawarkan SETELAH pesanan selesai. -->
        <RouterLink
          v-else
          :to="{ name: 'login' }"
          class="rounded-full px-3 py-1 transition hover:bg-white/10 hover:text-white"
        >
          Masuk
        </RouterLink>
      </div>
    </div>
  </div>

  <header class="sticky top-0 z-30 bg-white/95 shadow-[0_1px_0_rgba(28,25,23,0.07)] backdrop-blur-md">
    <div class="container-page flex h-16 items-center justify-between gap-4 sm:h-[4.5rem]">
      <RouterLink :to="{ name: 'home' }" class="shrink-0 transition hover:opacity-80" aria-label="Fuzta Pizza, ke beranda">
        <img :src="logo" alt="Fuzta Pizza" class="h-10 w-auto sm:h-11" />
      </RouterLink>

      <nav class="hidden items-center gap-1 text-[13px] font-semibold sm:flex" aria-label="Navigasi utama">
        <RouterLink
          v-for="link in navLinks"
          :key="link.label"
          :to="link.to"
          class="relative rounded-lg px-3.5 py-2 text-neutral-600 transition hover:text-emerald-800"
          :exact-active-class="link.highlight ? '!text-emerald-800 after:absolute after:inset-x-3.5 after:bottom-0 after:h-0.5 after:rounded-full after:bg-amber-400' : ''"
        >
          {{ link.label }}
        </RouterLink>
      </nav>

      <div class="flex items-center gap-2 text-sm">
        <RouterLink :to="{ name: 'menu' }" class="btn-primary hidden px-5 py-2.5 sm:inline-flex">
          Pesan sekarang
        </RouterLink>

        <RouterLink
          :to="{ name: 'checkout' }"
          class="relative grid h-10 w-10 place-items-center rounded-xl bg-emerald-50 text-emerald-800 transition hover:bg-emerald-100"
          exact-active-class="!bg-emerald-800 !text-white"
          :aria-label="cartLabel"
        >
          <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="9" cy="20" r="1.5" />
            <circle cx="18" cy="20" r="1.5" />
            <path d="M2 3h3l2.7 12.4a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 2-1.5L21 7H6" />
          </svg>
          <span
            v-if="cart.totalQuantity > 0"
            class="absolute -right-1.5 -top-1.5 grid h-5 min-w-5 place-items-center rounded-full bg-tomato px-1 text-[11px] font-bold leading-none text-white ring-2 ring-white animate-pop-in"
            aria-hidden="true"
          >
            {{ badgeText }}
          </span>
        </RouterLink>

        <p class="sr-only" aria-live="polite">
          {{ cart.totalQuantity > 0 ? `Pesanan berisi ${cart.totalQuantity} item` : 'Pesanan kosong' }}
        </p>
      </div>
    </div>

    <nav
      class="flex gap-1 overflow-x-auto border-t border-black/[0.06] px-4 py-1.5 text-[13px] font-semibold sm:hidden"
      aria-label="Navigasi mobile"
    >
      <RouterLink
        v-for="link in navLinks"
        :key="link.label"
        :to="link.to"
        class="shrink-0 rounded-full px-3.5 py-1.5 text-neutral-600 transition hover:bg-emerald-50 hover:text-emerald-800"
        :exact-active-class="link.highlight ? '!bg-emerald-800 !text-white' : ''"
      >
        {{ link.label }}
      </RouterLink>
    </nav>
  </header>

  <!-- Di luar <header> yang sticky: ikut tergulung agar header di HP tidak terlalu tinggi. -->
  <div v-if="showModeBar" class="border-b border-black/[0.06] bg-cream">
    <div class="container-page py-2">
      <OrderModeBar />
    </div>
  </div>
</template>
