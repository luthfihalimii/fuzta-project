<script setup lang="ts">
import { onMounted, ref } from 'vue'
import ProductCard from '@/components/product/ProductCard.vue'
import { productService } from '@/services/productService'
import { useBranchStore } from '@/stores/branch'
import type { Product } from '@/types/product'

const branch = useBranchStore()
const products = ref<Product[]>([])
const loading = ref(true)
const error = ref<string | null>(null)

onMounted(async () => {
  try {
    // TODO(backend): bila tersedia flag/endpoint terlaris, ganti slice ini
    await branch.load()
    products.value = (await productService.getProducts(branch.selectedId || undefined)).slice(0, 4)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Gagal memuat menu.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <section class="container-page pb-20 pt-14 sm:pt-16">
    <div class="section-head">
      <p class="eyebrow">Paling dicari</p>
      <h2 class="section-title mt-2">Menu Terlaris</h2>
    </div>

    <div v-if="loading" class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4" aria-busy="true">
      <div v-for="n in 4" :key="n" class="h-80 skeleton" />
    </div>

    <div v-else-if="error" class="card mx-auto max-w-sm px-6 py-10 text-center" role="alert">
      <p class="text-5xl" aria-hidden="true">😕</p>
      <h3 class="mt-3 text-base font-bold text-emerald-950">Menu gagal dimuat</h3>
      <p class="lede mt-1">{{ error }}</p>
      <RouterLink :to="{ name: 'menu' }" class="btn-primary mt-5">Coba di halaman menu</RouterLink>
    </div>

    <div v-else class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
      <ProductCard v-for="p in products" :key="p.id" :product="p" />
    </div>

    <div class="mt-10 text-center">
      <RouterLink :to="{ name: 'menu' }" class="btn-outline px-6 py-3 text-sm">
        Lihat semua menu
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M5 12h14M13 6l6 6-6 6" />
        </svg>
      </RouterLink>
    </div>
  </section>
</template>
