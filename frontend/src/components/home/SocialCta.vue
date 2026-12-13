<script setup lang="ts">
import { hasSocialLinks, socialLinks } from '@/config/social'

const showSocial = hasSocialLinks(socialLinks)
</script>

<template>
  <section class="container-page pb-20">
    <div class="relative overflow-hidden rounded-card-lg bg-amber-glow p-6 text-emerald-950 shadow-soft sm:p-10">
      <div class="pointer-events-none absolute inset-0 bg-grain opacity-50" aria-hidden="true" />
      <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-white/40 blur-3xl" aria-hidden="true" />

      <div class="relative grid items-center gap-6 md:grid-cols-[1.3fr_1fr]">
        <div>
          <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] text-emerald-800">Jangan ketinggalan</p>
          <h2 class="mt-2 font-display text-4xl font-extrabold leading-[1.02] tracking-[-0.035em] sm:text-5xl">
            Ikuti promo<br />terbaru kami
          </h2>
          <p class="mt-3 max-w-sm text-sm leading-relaxed text-emerald-900/80">
            Menu baru, promo musiman, dan penawaran cabang — semua diumumkan lebih dulu.
          </p>
        </div>

        <div class="grid gap-2.5">
          <RouterLink :to="{ name: 'menu' }" class="btn-primary w-full">
            Lihat menu sekarang
          </RouterLink>

          <!-- Tautan sosial hanya tampil bila sudah dikonfigurasi -->
          <a
            v-if="showSocial && socialLinks.instagram"
            :href="socialLinks.instagram"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex w-full items-center justify-center gap-2 rounded-full bg-white/80 px-6 py-3 text-sm font-bold text-emerald-950 ring-1 ring-emerald-900/10 transition hover:bg-white"
          >
            Instagram
          </a>
          <a
            v-if="showSocial && socialLinks.whatsapp"
            :href="socialLinks.whatsapp"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex w-full items-center justify-center gap-2 rounded-full bg-white/80 px-6 py-3 text-sm font-bold text-emerald-950 ring-1 ring-emerald-900/10 transition hover:bg-white"
          >
            WhatsApp
          </a>

          <p v-if="!showSocial" class="text-center text-[11px] font-medium text-emerald-900/60">
            Tautan sosial belum tersedia.
          </p>
        </div>
      </div>
    </div>
  </section>
</template>
