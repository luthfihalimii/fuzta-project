<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import CartBar from '@/components/cart/CartBar.vue'
import DemoBanner from '@/components/layout/DemoBanner.vue'
import Header from '@/components/layout/Header.vue'
import Footer from '@/components/layout/Footer.vue'
import ToastNotification from '@/components/common/ToastNotification.vue'
import { useCartStore } from '@/stores/cart'

const route = useRoute()
const cart = useCartStore()

/** Bar "Lihat pesanan" hanya di halaman memilih menu; di checkout sudah ada tombolnya sendiri. */
const cartBarVisible = computed(
  () => cart.totalQuantity > 0 && (route.name === 'home' || route.name === 'menu'),
)
</script>

<template>
  <!-- Lompat ke konten: membantu pengguna keyboard & screen reader. -->
  <a
    href="#main-content"
    class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-full focus:bg-emerald-700 focus:px-5 focus:py-2.5 focus:text-sm focus:font-bold focus:text-white"
  >
    Lompat ke konten utama
  </a>

  <div class="flex min-h-screen flex-col bg-neutral-50" :class="cartBarVisible ? 'pb-24' : ''">
    <DemoBanner />
    <Header />
    <main id="main-content" class="flex-1" tabindex="-1">
      <RouterView />
    </main>
    <Footer />
  </div>
  <CartBar :visible="cartBarVisible" />
  <ToastNotification />
</template>
