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

        <ul class="relative mt-auto grid gap-2.5 text-xs font-medium text-white/80">
          <li class="flex items-center gap-3 border-t border-white/15 pt-2.5">
            Pesan tanpa antre
          </li>
          <li class="flex items-center gap-3 border-t border-white/15 pt-2.5">
            Simpan alamat favorit
          </li>
          <li class="flex items-center gap-3 border-t border-white/15 pt-2.5">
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
