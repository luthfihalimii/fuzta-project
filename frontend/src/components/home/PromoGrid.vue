<script setup lang="ts">
/**
 * Kartu promo/keunggulan.
 *
 * CATATAN: tanggal promo sengaja tidak ditampilkan karena sumber datanya
 * belum ada (masih konten statis). Jangan menambahkan tanggal karangan.
 */
interface Promo {
  id: string
  tag: string
  title: string
  body: string
  emoji: string
  /** Hanya satu kartu yang diberi aksen penuh agar tidak ramai. */
  accent?: boolean
}

const promos: Promo[] = [
  {
    id: 'fast-delivery',
    tag: 'Layanan',
    title: 'Fast Delivery',
    body: 'Diantar panas ke pintu Anda dalam 30 menit.',
    emoji: '🛵',
    accent: true,
  },
  {
    id: 'custom',
    tag: 'Fitur',
    title: 'Bikin sesuai selera',
    body: 'Pilih ukuran, lalu tambah topping favoritmu.',
    emoji: '🍕',
  },
  {
    id: 'double-king',
    tag: 'Unggulan',
    title: 'Double King Cheese',
    body: 'Keju tebal dua lapis untuk pecinta keju.',
    emoji: '🧀',
  },
  {
    id: 'burger-day',
    tag: 'Promo',
    title: 'Burger Day',
    body: 'Diskon 50% untuk menu pilihan.',
    emoji: '🍔',
  },
  {
    id: 'pesto-tacos',
    tag: 'Promo',
    title: 'Pesto Tacos',
    body: 'Diskon 18% untuk pembelian 3 pcs.',
    emoji: '🌮',
  },
]
</script>

<template>
  <!-- TODO: ganti isi promo dengan promo asli mitra saat datanya tersedia -->
  <section class="container-page py-16">
    <div class="mb-8 flex flex-wrap items-end justify-between gap-3">
      <div>
        <p class="eyebrow">Promo &amp; layanan</p>
        <h2 class="section-title mt-2">Deals seru</h2>
      </div>
      <RouterLink :to="{ name: 'menu' }" class="btn-ghost">
        Lihat semua menu
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M5 12h14M13 6l6 6-6 6" />
        </svg>
      </RouterLink>
    </div>

    <!-- 2 kartu besar -->
    <div class="grid gap-4 sm:grid-cols-2">
      <article
        v-for="promo in promos.slice(0, 2)"
        :key="promo.id"
        class="group relative flex min-h-[15rem] flex-col justify-between overflow-hidden rounded-card p-6 shadow-soft ring-1 ring-black/[0.06] transition duration-300 hover:-translate-y-1 hover:shadow-lift"
        :class="promo.accent ? 'bg-emerald-800 text-white' : 'bg-white text-emerald-950'"
      >
        <div class="pointer-events-none absolute inset-0 bg-grain opacity-40" aria-hidden="true" />

        <div class="relative">
          <span
            class="inline-flex items-center rounded-full px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-[0.16em]"
            :class="promo.accent ? 'bg-white/15 text-amber-200' : 'bg-cream text-tomato'"
          >
            {{ promo.tag }}
          </span>
          <h3 class="mt-3 text-2xl font-extrabold leading-tight tracking-[-0.02em]">{{ promo.title }}</h3>
          <p class="mt-2 max-w-[20rem] text-sm leading-relaxed" :class="promo.accent ? 'text-white/75' : 'text-neutral-600'">
            {{ promo.body }}
          </p>
        </div>

        <div class="relative mt-6 flex items-end justify-between gap-3">
          <RouterLink
            :to="{ name: 'menu' }"
            class="inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-xs font-bold transition group-hover:gap-2.5"
            :class="promo.accent ? 'bg-amber-400 text-emerald-950 hover:brightness-105' : 'bg-emerald-800 text-white hover:bg-emerald-900'"
          >
            Lihat menu
            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M5 12h14M13 6l6 6-6 6" />
            </svg>
          </RouterLink>
          <span class="text-5xl transition duration-300 group-hover:-translate-y-1 group-hover:scale-105" aria-hidden="true">
            {{ promo.emoji }}
          </span>
        </div>
      </article>
    </div>

    <!-- 3 kartu ringkas -->
    <div class="mt-4 grid gap-4 sm:grid-cols-3">
      <article
        v-for="promo in promos.slice(2)"
        :key="promo.id"
        class="group flex items-center gap-3 rounded-card bg-white p-4 shadow-soft ring-1 ring-black/[0.06] transition duration-300 hover:-translate-y-0.5 hover:shadow-lift"
      >
        <span class="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-cream text-2xl" aria-hidden="true">
          {{ promo.emoji }}
        </span>
        <div class="min-w-0 flex-1">
          <p class="text-[10px] font-extrabold uppercase tracking-[0.14em] text-tomato">{{ promo.tag }}</p>
          <h3 class="mt-0.5 truncate text-sm font-extrabold tracking-tight text-emerald-950">{{ promo.title }}</h3>
          <p class="mt-0.5 line-clamp-2 text-[11px] leading-relaxed text-neutral-500">{{ promo.body }}</p>
        </div>
        <RouterLink
          :to="{ name: 'menu' }"
          class="grid h-8 w-8 shrink-0 place-items-center rounded-full text-neutral-300 transition group-hover:bg-emerald-50 group-hover:text-emerald-700"
          :aria-label="`Lihat menu untuk ${promo.title}`"
        >
          <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M9 6l6 6-6 6" />
          </svg>
        </RouterLink>
      </article>
    </div>
  </section>
</template>
