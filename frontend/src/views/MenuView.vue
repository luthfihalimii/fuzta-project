<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import ProductCard from '@/components/product/ProductCard.vue'
import { productService } from '@/services/productService'
import { useBranchStore } from '@/stores/branch'
import type { Product } from '@/types/product'

const branch = useBranchStore()

const products = ref<Product[]>([])
const loading = ref(true)
const error = ref<string | null>(null)

const search = ref('')
const activeCategory = ref<string>('all')

let requestId = 0

async function load(): Promise<void> {
  const current = ++requestId
  loading.value = true
  error.value = null
  try {
    // Cabang dipilih di bar atas; menu mengikuti cabang itu.
    await branch.load()
    const result = await productService.getProducts(branch.selectedId || undefined)
    if (current !== requestId) return
    products.value = result
  } catch (e) {
    if (current !== requestId) return
    error.value = e instanceof Error ? e.message : 'Gagal memuat menu.'
  } finally {
    if (current === requestId) loading.value = false
  }
}

/** "Coba lagi" harus melewati cache, kalau tidak hasil gagal ikut tersimpan. */
function retry(): void {
  productService.invalidate()
  void load()
}

function resetFilter(): void {
  search.value = ''
  activeCategory.value = 'all'
}

onMounted(load)

// Ganti cabang di bar atas -> muat ulang menu cabang itu.
watch(
  () => branch.selectedId,
  (id, previous) => {
    if (id && id !== previous) {
      activeCategory.value = 'all'
      void load()
    }
  },
)

const categories = computed(() => {
  const map = new Map<string, string>()
  for (const product of products.value) {
    if (product.category) map.set(product.category.id, product.category.name)
  }
  return [...map.entries()].map(([id, name]) => ({ id, name }))
})

const filtered = computed(() => {
  const keyword = search.value.trim().toLowerCase()

  return products.value.filter((product) => {
    const matchCategory = activeCategory.value === 'all' || product.category?.id === activeCategory.value
    const matchKeyword =
      keyword === '' ||
      product.name.toLowerCase().includes(keyword) ||
      product.description.toLowerCase().includes(keyword)

    return matchCategory && matchKeyword
  })
})
</script>

<template>
  <!-- Banner halaman: judul putih di atas hijau dengan tepi sobek, seperti halaman "Categories" pada referensi. -->
  <div class="page-banner torn-bottom">
    <div class="pointer-events-none absolute inset-0 bg-grain opacity-60" aria-hidden="true" />
    <div class="pointer-events-none absolute -right-20 -top-16 h-64 w-64 rounded-full bg-emerald-400/20 blur-3xl" aria-hidden="true" />
    <div class="container-page relative text-center">
      <h1 class="font-display text-3xl font-black leading-[1.1] tracking-[-0.025em] sm:text-5xl" style="font-stretch: 118%">
        Mau pizza apa hari ini?
      </h1>
      <p class="mt-3 text-sm text-white/85">Ketuk tambah, lalu lanjut ke pesanan. Tanpa perlu daftar.</p>
      <p class="mt-4 text-xs font-semibold text-amber-300" aria-hidden="true">
        <span class="text-white/70">Beranda</span> <span class="mx-1">/</span> Menu
      </p>
    </div>
  </div>

  <section class="container-page py-8 sm:py-10">

    <!-- Pencarian & kategori -->
    <div v-if="!loading && !error" class="mb-6 grid gap-3">
      <label class="relative block">
        <span class="sr-only">Cari menu</span>
        <svg class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-neutral-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
          <circle cx="11" cy="11" r="7" />
          <path d="M20 20l-3.5-3.5" />
        </svg>
        <input v-model="search" type="search" placeholder="Cari pizza, contoh: keju" class="field pl-11" />
      </label>

      <div
        v-if="categories.length > 1"
        class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0"
        role="group"
        aria-label="Kategori menu"
      >
        <button
          type="button"
          class="chip shrink-0"
          :class="activeCategory === 'all' ? 'chip-active' : 'chip-idle'"
          :aria-pressed="activeCategory === 'all'"
          @click="activeCategory = 'all'"
        >
          Semua
        </button>
        <button
          v-for="category in categories"
          :key="category.id"
          type="button"
          class="chip shrink-0"
          :class="activeCategory === category.id ? 'chip-active' : 'chip-idle'"
          :aria-pressed="activeCategory === category.id"
          @click="activeCategory = category.id"
        >
          {{ category.name }}
        </button>
      </div>
    </div>

    <!-- Loading -->
    <div v-if="loading" class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3" aria-busy="true">
      <div v-for="n in 6" :key="n" class="h-72 skeleton" />
    </div>

    <!-- Error -->
    <div v-else-if="error" class="card mx-auto max-w-sm px-6 py-10 text-center" role="alert">
      <p class="text-5xl" aria-hidden="true">😕</p>
      <h2 class="mt-3 text-base font-bold text-emerald-950">Menu gagal dimuat</h2>
      <p class="lede mt-1">{{ error }}</p>
      <button type="button" class="btn-primary mt-5" @click="retry">Coba lagi</button>
    </div>

    <!-- Tidak ada hasil -->
    <div v-else-if="filtered.length === 0" class="card mx-auto max-w-sm px-6 py-10 text-center">
      <p class="text-5xl" aria-hidden="true">🔍</p>
      <h2 class="mt-3 text-base font-bold text-emerald-950">Menu tidak ditemukan</h2>
      <p class="lede mt-1">Coba kata kunci lain atau pilih kategori "Semua".</p>
      <button type="button" class="btn-primary mt-5" @click="resetFilter">Reset filter</button>
    </div>

    <!-- Daftar produk -->
    <div v-else class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
      <ProductCard v-for="p in filtered" :key="p.id" :product="p" />
    </div>
  </section>
</template>
