<script setup lang="ts">
import { hasSocialLinks, socialLinks } from '@/config/social'

const showSocial = hasSocialLinks(socialLinks)
</script>

<template>
  <section class="container-page pb-20">
    <!-- Banner hijau dengan tombol putih, seperti banner "Customize your own pizza" pada referensi. -->
    <div class="relative overflow-hidden rounded-card-lg bg-basil-glow p-6 text-white shadow-lift sm:p-10">
      <div class="pointer-events-none absolute inset-0 bg-grain opacity-50" aria-hidden="true" />
      <div class="pointer-events-none absolute -right-10 -top-10 h-56 w-56 rounded-full bg-amber-300/20 blur-3xl" aria-hidden="true" />
      <span class="pointer-events-none absolute -bottom-5 right-4 hidden rotate-[-12deg] text-[7.5rem] leading-none opacity-90 drop-shadow-2xl md:block" aria-hidden="true">🍕</span>

      <div class="relative grid items-center gap-6 md:grid-cols-[1.3fr_1fr]">
        <div>
          <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] text-amber-300">Jangan ketinggalan</p>
          <h2 class="mt-2 font-display text-3xl font-extrabold leading-[1.1] tracking-[-0.025em] sm:text-[2.6rem]" style="font-stretch: 118%">
            Ikuti promo<br />terbaru kami
          </h2>
          <p class="mt-3 max-w-sm text-sm leading-relaxed text-white/80">
            Menu baru, promo musiman, dan penawaran cabang — semua diumumkan lebih dulu.
          </p>
        </div>

        <div class="grid gap-2.5 md:justify-items-end md:pr-32">
          <RouterLink
            :to="{ name: 'menu' }"
            class="inline-flex w-full items-center justify-center rounded-xl bg-white px-6 py-3 text-sm font-bold text-emerald-950 shadow-soft transition hover:-translate-y-0.5 hover:bg-amber-50 motion-reduce:hover:translate-y-0 md:w-auto"
          >
            Lihat menu sekarang
          </RouterLink>

          <!-- Tautan sosial hanya tampil bila sudah dikonfigurasi -->
          <a
            v-if="showSocial && socialLinks.instagram"
            :href="socialLinks.instagram"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-white/40 px-6 py-3 text-sm font-bold text-white transition hover:bg-white/10 md:w-auto"
          >
            Instagram
          </a>
          <a
            v-if="showSocial && socialLinks.whatsapp"
            :href="socialLinks.whatsapp"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-white/40 px-6 py-3 text-sm font-bold text-white transition hover:bg-white/10 md:w-auto"
          >
            WhatsApp
          </a>

          <p v-if="!showSocial" class="text-center text-[11px] font-medium text-white/60">
            Tautan sosial belum tersedia.
          </p>
        </div>
      </div>
    </div>
  </section>
</template>
