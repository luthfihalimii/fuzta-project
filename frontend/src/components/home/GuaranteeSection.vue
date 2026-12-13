<script setup lang="ts">
import halal from '@/assets/logo-halal.png'
</script>

<template>
  <section class="torn-both bg-basil-glow py-24 text-white">
    <div class="container-page grid items-center gap-12 md:grid-cols-2">
      <div class="text-center md:text-left">
        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-amber-400">Janji kami</p>
        <h2 class="mt-1 font-display text-5xl font-extrabold leading-[1.0] tracking-[-0.04em] sm:text-6xl">Garansi</h2>
        <p class="mx-auto my-5 max-w-sm text-sm leading-relaxed text-white/80 md:mx-0">
          Segar, panas, dan dikemas rapi. Seluruh menu Fuzta Pizza bersertifikat halal dan diantar tepat waktu.
        </p>
        <RouterLink :to="{ name: 'menu' }" class="btn-amber">Lihat menu</RouterLink>
      </div>

      <div class="grid grid-cols-2 items-center gap-4">
        <div class="col-span-2 rounded-card bg-white/95 p-5 text-center shadow-lift">
          <img :src="halal" alt="Sertifikat Halal Indonesia" class="mx-auto h-24 w-auto" />
          <p class="mt-2 text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-950">Halal Indonesia</p>
        </div>
        <div class="rounded-card-sm bg-white/10 p-4 text-center ring-1 ring-inset ring-white/15">
          <p class="text-3xl" aria-hidden="true">🛵</p>
          <p class="mt-1 text-[11px] font-semibold text-white/80">Antar cepat</p>
        </div>
        <div class="rounded-card-sm bg-white/10 p-4 text-center ring-1 ring-inset ring-white/15">
          <p class="text-3xl" aria-hidden="true">🔥</p>
          <p class="mt-1 text-[11px] font-semibold text-white/80">Selalu panas</p>
        </div>
      </div>
    </div>
  </section>
</template>
