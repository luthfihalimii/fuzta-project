<script setup lang="ts">
import { useCartStore } from '@/stores/cart'
import { formatRupiah } from '@/utils/format'

/**
 * Bar melayang pengganti halaman Keranjang: jumlah item + subtotal, sekali
 * ketuk langsung ke checkout (daftar item bisa diubah di sana).
 */
defineProps<{ visible: boolean }>()

const cart = useCartStore()
</script>

<template>
  <Transition
    enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
    enter-from-class="translate-y-full opacity-0"
    leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
    leave-to-class="translate-y-full opacity-0"
  >
    <div
      v-if="visible"
      class="pointer-events-none fixed inset-x-0 bottom-0 z-30 px-4 pb-[max(0.75rem,env(safe-area-inset-bottom))] pt-2"
    >
      <RouterLink
        :to="{ name: 'checkout' }"
        class="pointer-events-auto mx-auto flex max-w-xl items-center justify-between gap-4 rounded-full bg-emerald-800 py-2.5 pl-5 pr-2.5 text-white shadow-lift ring-1 ring-white/10 transition hover:bg-emerald-900"
        :aria-label="`Lihat pesanan, ${cart.totalQuantity} item, ${formatRupiah(cart.subtotal)}`"
      >
        <span class="flex items-center gap-3">
          <span class="grid h-7 min-w-7 place-items-center rounded-full bg-amber-400 px-1.5 text-xs font-extrabold tabular-nums text-emerald-950">
            {{ cart.totalQuantity > 99 ? '99+' : cart.totalQuantity }}
          </span>
          <span class="text-sm font-semibold">Lihat pesanan</span>
        </span>
        <span class="flex items-center gap-2.5">
          <span class="text-sm font-extrabold tabular-nums">{{ formatRupiah(cart.subtotal) }}</span>
          <span class="grid h-9 w-9 place-items-center rounded-full bg-white/15" aria-hidden="true">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
              <path d="M5 12h14M13 6l6 6-6 6" />
            </svg>
          </span>
        </span>
      </RouterLink>
    </div>
  </Transition>
</template>
