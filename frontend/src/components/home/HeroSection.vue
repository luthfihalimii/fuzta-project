<script setup lang="ts">
import { computed, ref } from 'vue'
import { useBranchStore } from '@/stores/branch'
import type { Product } from '@/types/product'
import { formatRupiah } from '@/utils/format'

const branch = useBranchStore()
const props = defineProps<{ products: Product[]; loading: boolean }>()

/** Spotlight: dahulukan produk bervarian (pizza), bukan minuman. */
const featured = computed<Product | null>(() => {
  const withVariants = props.products.find((p) => (p.variants ?? []).length > 0)
  return withVariants ?? props.products[0] ?? null
})

const featuredPrice = computed(() => {
  if (!featured.value) return null
  const variants = featured.value.variants ?? []
  return variants.length > 0 ? Math.min(...variants.map((v) => v.price)) : featured.value.price
})

const failedImage = ref<string | null>(null)

const badges = computed(() => {
  const selected = branch.selected
  return [
    'Halal MUI',
    selected?.isClosedAllDay ? 'Tutup hari ini' : selected ? `${selected.opensAt}–${selected.closesAt} WIB` : null,
    branch.branches.length > 0 ? `${branch.branches.length} Cabang` : null,
  ].filter((b): b is string => b !== null)
})
</script>

<template>
  <!-- Hero hijau penuh dengan tepi kertas sobek atas-bawah, seperti referensi. -->
  <section class="torn-both relative overflow-hidden bg-basil-glow text-white">
    <div class="pointer-events-none absolute inset-0 bg-grain opacity-60" aria-hidden="true" />
    <div class="pointer-events-none absolute -right-24 top-0 h-[28rem] w-[28rem] rounded-full bg-emerald-400/20 blur-3xl" aria-hidden="true" />
    <div class="pointer-events-none absolute -bottom-28 -left-20 h-72 w-72 rounded-full bg-amber-300/10 blur-3xl" aria-hidden="true" />

    <div class="container-page relative py-14 sm:py-20 lg:py-24">
      <div class="grid items-center gap-10 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)] lg:gap-6">
        <!-- ============ KIRI: teks ============ -->
        <div class="min-w-0 text-center lg:text-left">
          <p class="text-[11px] font-bold uppercase tracking-[0.22em] text-amber-300">
            Pizza to remember
          </p>

          <h1 class="display-hero mt-4 text-white">
            Pizza Halal,<br />
            Creamy, Crunchy,<br />
            <span class="text-amber-300">dan Bikin Nagih.</span>
          </h1>

          <p class="mx-auto mt-6 max-w-[32rem] text-[15px] leading-[1.7] text-white/85 lg:mx-0">
            Dari loyang klasik sampai varian keju berlapis, Fuzta Pizza hadir dengan
            adonan segar dan mozzarella bersertifikat halal.
          </p>

          <!-- Dua tombol -->
          <div class="mt-8 flex flex-wrap items-center justify-center gap-3 lg:justify-start">
            <RouterLink
              :to="{ name: 'menu' }"
              class="inline-flex items-center justify-center rounded-xl bg-white px-8 py-3.5 text-sm font-bold text-emerald-950 shadow-lift transition hover:-translate-y-0.5 hover:bg-amber-50 motion-reduce:hover:translate-y-0"
            >
              Pesan sekarang
            </RouterLink>
            <a
              href="#cara-pesan"
              class="inline-flex items-center justify-center rounded-xl border border-white/40 px-8 py-3.5 text-sm font-bold text-white transition hover:border-white hover:bg-white/10"
            >
              Cara Pesan
            </a>
          </div>

          <!-- Badge -->
          <ul v-if="badges.length > 0" class="mt-7 flex flex-wrap items-center justify-center gap-2 lg:justify-start">
            <li
              v-for="badge in badges"
              :key="badge"
              class="rounded-full bg-white/10 px-4 py-2 text-xs font-bold text-white ring-1 ring-white/25 backdrop-blur-sm"
            >
              {{ badge }}
            </li>
          </ul>
        </div>

        <!-- ============ KANAN: satu foto besar ============ -->
        <div class="relative mx-auto w-full max-w-[28rem] sm:max-w-[34rem] lg:mx-0 lg:-mr-16 lg:max-w-none">
          <img
            v-if="featured?.imageUrl && featured.imageUrl !== failedImage"
            :src="featured.imageUrl"
            :alt="featured.name"
            class="relative aspect-[4/3] w-full rounded-[1.75rem] object-cover shadow-[0_40px_50px_-20px_rgba(2,44,34,0.8)] ring-4 ring-white/20"
            @error="failedImage = featured.imageUrl"
          />

          <div v-else class="relative grid aspect-[4/3] w-full place-items-center" aria-hidden="true">
            <span class="text-[11rem] leading-none drop-shadow-2xl sm:text-[14rem]">🍕</span>
          </div>

          <!-- Keterangan produk unggulan -->
          <div v-if="loading || featured" class="absolute -bottom-4 left-2 z-20 w-[16rem] max-w-[95%] rounded-2xl bg-white px-4 py-3 text-emerald-950 shadow-lift">
            <p class="text-[10px] font-bold uppercase tracking-[0.2em] text-tomato">Menu pilihan</p>
            <div class="mt-0.5 flex items-baseline justify-between gap-3">
              <p class="truncate text-sm font-extrabold tracking-tight">
                {{ loading ? 'Memuat…' : featured?.name }}
              </p>
              <p v-if="featuredPrice !== null" class="shrink-0 text-xs font-extrabold text-emerald-800">
                {{ formatRupiah(featuredPrice) }}
              </p>
            </div>
            <p class="mt-0.5 text-[11px] text-neutral-500">{{ branch.deliveryAvailable ? 'Ambil sendiri atau diantar.' : 'Ambil di cabang.' }}</p>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
