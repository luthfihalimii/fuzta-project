<script setup lang="ts">
import logo from '@/assets/logo-fuzta.png'
import halal from '@/assets/logo-halal.png'
import { useMock } from '@/config/env'
</script>

<template>
  <footer class="mt-8 border-t border-black/[0.06] bg-crust/60">
    <div class="container-page grid gap-10 py-12 sm:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1fr]">
      <div>
        <img :src="logo" alt="Fuzta Pizza" class="h-10 w-auto" />
        <p class="lede mt-3 max-w-xs">
          Pizza halal dengan adonan segar, dipanggang saat dipesan, dan diantar panas ke pintu Anda.
        </p>
        <p v-if="useMock" class="mt-3 inline-block rounded-full bg-amber-100 px-3 py-1 text-[11px] font-bold text-amber-900">
          Mode demo — data dummy
        </p>
      </div>

      <nav aria-label="Navigasi footer">
        <h2 class="font-display text-sm font-extrabold text-emerald-950" style="font-stretch: 110%">Jelajahi</h2>
        <ul class="mt-3 grid gap-2.5 text-sm font-semibold">
          <li><RouterLink :to="{ name: 'home' }" class="text-neutral-600 transition hover:text-emerald-800">Beranda</RouterLink></li>
          <li><RouterLink :to="{ name: 'menu' }" class="text-neutral-600 transition hover:text-emerald-800">Menu pizza</RouterLink></li>
          <li><RouterLink :to="{ name: 'about' }" class="text-neutral-600 transition hover:text-emerald-800">Tentang kami</RouterLink></li>
          <li><RouterLink :to="{ name: 'home', hash: '#cara-pesan' }" class="text-neutral-600 transition hover:text-emerald-800">Cara pesan</RouterLink></li>
        </ul>
      </nav>

      <div>
        <h2 class="font-display text-sm font-extrabold text-emerald-950" style="font-stretch: 110%">Jaminan kami</h2>
        <div class="mt-3 flex items-center gap-3">
          <span class="grid shrink-0 place-items-center rounded-xl bg-white p-2 ring-1 ring-neutral-200">
            <img :src="halal" alt="Bersertifikat Halal Indonesia" class="h-12 w-auto" />
          </span>
          <p class="text-xs leading-relaxed text-neutral-600">
            Seluruh menu bersertifikat halal.<br />Segar, panas, dan dikemas rapi.
          </p>
        </div>
      </div>
    </div>

    <div class="border-t border-black/[0.06] bg-emerald-950">
      <div class="container-page flex flex-col items-center justify-between gap-2 py-4 text-xs text-white/70 sm:flex-row">
        <p>© {{ new Date().getFullYear() }} Fuzta Pizza. Semua hak dilindungi.</p>
        <p>Dibuat dengan 🍕 di Indonesia</p>
      </div>
    </div>
  </footer>
</template>
