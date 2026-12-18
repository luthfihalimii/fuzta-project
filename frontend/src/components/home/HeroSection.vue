<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { productService } from '@/services/productService'
import { useBranchStore } from '@/stores/branch'
import type { Product } from '@/types/product'
import { formatRupiah } from '@/utils/format'

const branch = useBranchStore()
const products = ref<Product[]>([])
const loading = ref(true)

onMounted(async () => {
  try {
    await branch.load()
    products.value = await productService.getProducts(branch.selectedId || undefined)
  } catch {
    products.value = []
  } finally {
    loading.value = false
  }
})

/** Spotlight: dahulukan produk bervarian (pizza), bukan minuman. */
const featured = computed<Product | null>(() => {
  const withVariants = products.value.find((p) => (p.variants ?? []).length > 0)
  return withVariants ?? products.value[0] ?? null
})

const featuredPrice = computed(() => {
  if (!featured.value) return null
  const variants = featured.value.variants ?? []
  return variants.length > 0 ? Math.min(...variants.map((v) => v.price)) : featured.value.price
})

const badges = computed(() => {
  const selected = branch.selected
  return [
    'Halal MUI',
    selected ? `${selected.opensAt}–${selected.closesAt} WIB` : null,
    branch.branches.length > 0 ? `${branch.branches.length} Cabang` : null,
  ].filter((b): b is string => b !== null)
})
</script>

<template>
  <section class="relative overflow-hidden bg-[radial-gradient(130%_120%_at_78%_-10%,#FEF0C7_0%,#FDFBF6_42%,#F8F1E4_100%)]">
    <div class="pointer-events-none absolute inset-0 bg-grain opacity-70" aria-hidden="true" />

    <div class="container-page relative py-8 sm:py-16">
      <div class="grid items-center gap-12 lg:grid-cols-[minmax(0,1fr)_minmax(0,26rem)] lg:gap-16">
        <!-- ============ KIRI: teks ============ -->
        <div class="min-w-0 text-center lg:text-left">
          <p class="text-[11px] font-bold uppercase tracking-[0.22em] text-tomato">
            Pizza to remember
          </p>

          <h1 class="display-hero mt-5 text-emerald-950">
            Pizza Halal,<br />
            Creamy, Crunchy,<br />
            dan Bikin Nagih.
          </h1>

          <p class="mx-auto mt-6 max-w-[32rem] text-[15px] leading-[1.7] text-neutral-600 lg:mx-0">
            Dari loyang klasik sampai varian keju berlapis, Fuzta Pizza hadir dengan
            adonan segar dan mozzarella bersertifikat halal.
          </p>

          <!-- Dua tombol pil -->
          <div class="mt-8 flex flex-wrap items-center justify-center gap-3 lg:justify-start">
            <RouterLink :to="{ name: 'menu' }" class="btn-primary px-8 py-4 text-base">
              Pesan sekarang
            </RouterLink>
            <a
              href="#cara-pesan"
              class="inline-flex items-center justify-center rounded-full bg-white px-8 py-4 text-base font-bold text-emerald-950 ring-1 ring-neutral-300 transition hover:ring-2 hover:ring-emerald-700"
            >
              Cara Pesan
            </a>
          </div>

          <!-- Badge garis -->
          <ul v-if="badges.length > 0" class="mt-7 flex flex-wrap items-center justify-center gap-2 lg:justify-start">
            <li
              v-for="badge in badges"
              :key="badge"
              class="rounded-full bg-white/70 px-4 py-2 text-xs font-bold text-emerald-950 ring-1 ring-neutral-200"
            >
              {{ badge }}
            </li>
          </ul>
        </div>

        <!-- ============ KANAN: kartu spotlight ============ -->
        <div class="mx-auto w-full max-w-[24rem] lg:mx-0">
          <div class="relative rounded-[2rem] bg-gradient-to-br from-amber-200 via-amber-100 to-crust p-[7px] shadow-lift">
            <!-- Badge menempel di tepi atas-kanan -->
            <span class="absolute -right-2 -top-3 z-20 rounded-full bg-tomato px-4 py-2 text-[11px] font-extrabold text-white shadow-soft ring-2 ring-white">
              Favorite Picks
            </span>

            <div class="overflow-hidden rounded-[1.55rem] bg-white">
              <!-- Panggung produk -->
              <div class="relative grid aspect-[5/4] place-items-center bg-gradient-to-br from-amber-50 via-white to-crust/50">
                <div class="absolute h-3/4 w-3/4 rounded-full bg-white/70" aria-hidden="true" />
                <img
                  v-if="featured?.imageUrl"
                  :src="featured.imageUrl"
                  :alt="featured.name"
                  class="relative h-full w-full object-cover"
                />
                <span v-else class="relative text-[6rem] drop-shadow-xl" aria-hidden="true">🍕</span>
              </div>

              <!-- Keterangan di dalam kartu, tanpa tumpang tindih -->
              <div class="border-t border-neutral-100 px-5 py-4">
                <p class="text-[10px] font-bold uppercase tracking-[0.2em] text-tomato">Now spotlight</p>
                <div class="mt-1 flex items-baseline justify-between gap-3">
                  <p class="truncate text-base font-extrabold tracking-tight text-emerald-950">
                    {{ loading ? 'Memuat…' : featured?.name ?? 'Belum ada menu' }}
                  </p>
                  <p v-if="featuredPrice !== null" class="shrink-0 text-sm font-extrabold text-emerald-900">
                    {{ formatRupiah(featuredPrice) }}
                  </p>
                </div>
                <p class="mt-0.5 text-[11px] text-neutral-500">Ambil sendiri atau diantar.</p>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
