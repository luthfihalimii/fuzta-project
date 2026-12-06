<script setup lang="ts">
defineProps<{ title: string; subtitle: string }>()
</script>

<template>
  <section class="container-page py-10 sm:py-14">
    <div class="card mx-auto grid max-w-4xl overflow-hidden lg:grid-cols-[1fr_1.1fr]">
      <!-- Panel merek -->
      <aside class="relative hidden overflow-hidden bg-basil-glow p-8 text-white lg:flex lg:flex-col lg:justify-between">
        <div class="pointer-events-none absolute inset-0 bg-grain opacity-60" aria-hidden="true" />
        <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-emerald-400/20 blur-3xl" aria-hidden="true" />

        <div class="relative">
          <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-amber-300">Fuzta Pizza</p>
          <h2 class="mt-3 font-display text-4xl font-extrabold leading-[1.02] tracking-[-0.035em]">
            Pizza panas,<br />diantar cepat
          </h2>
        </div>

        <div class="relative mt-10 grid place-items-center">
          <span class="animate-float text-[7rem] drop-shadow-2xl" aria-hidden="true">🍕</span>
        </div>

        <ul class="relative mt-10 grid gap-2.5 text-xs font-medium text-white/80">
          <li class="flex items-center gap-2">
            <span class="grid h-4 w-4 place-items-center rounded-full bg-amber-400 text-[10px] font-black text-emerald-950" aria-hidden="true">✓</span>
            Pesan tanpa antre
          </li>
          <li class="flex items-center gap-2">
            <span class="grid h-4 w-4 place-items-center rounded-full bg-amber-400 text-[10px] font-black text-emerald-950" aria-hidden="true">✓</span>
            Simpan alamat favorit
          </li>
          <li class="flex items-center gap-2">
            <span class="grid h-4 w-4 place-items-center rounded-full bg-amber-400 text-[10px] font-black text-emerald-950" aria-hidden="true">✓</span>
            Lacak status pesanan
          </li>
        </ul>
      </aside>

      <!-- Panel form -->
      <div class="p-6 sm:p-8">
        <div class="mb-6 text-center lg:text-left">
          <p class="eyebrow">Akun</p>
          <h1 class="page-title mt-1">{{ title }}</h1>
          <p class="lede mt-1">{{ subtitle }}</p>
        </div>

        <slot />
      </div>
    </div>
  </section>
</template>
