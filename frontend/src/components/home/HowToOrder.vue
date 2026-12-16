<script setup lang="ts">
const steps = [
  {
    title: 'Pilih menu',
    body: 'Ketuk Tambah pada pizza favoritmu. Kalau ada pilihan ukuran atau topping, pilih langsung di situ.',
  },
  {
    title: 'Isi nama & nomor HP',
    body: 'Tanpa daftar akun. Pilih ambil sendiri atau diantar, lalu isi data singkat.',
  },
  {
    title: 'Bayar & pantau',
    body: 'Buat pesanan, bayar, lalu pantau statusnya lewat tautan yang bisa kamu simpan.',
  },
]
</script>

<template>
  <section id="cara-pesan" class="container-page scroll-mt-24 pb-8 sm:pb-12">
    <div class="mb-8 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="section-title">Cara pesan</h2>
      </div>
      <RouterLink :to="{ name: 'menu' }" class="btn-ghost">
        Mulai pesan
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M5 12h14M13 6l6 6-6 6" />
        </svg>
      </RouterLink>
    </div>

    <ol class="grid gap-px overflow-hidden rounded-card bg-neutral-200/70 ring-1 ring-black/[0.06] sm:grid-cols-3">
      <li
        v-for="step in steps"
        :key="step.title"
        class="group relative bg-white p-6 transition duration-300 hover:bg-cream sm:p-8"
      >
        <h3 class="mt-2 text-base font-extrabold text-emerald-950">{{ step.title }}</h3>
        <p class="mt-2 text-sm leading-relaxed text-neutral-600">{{ step.body }}</p>

      </li>
    </ol>
  </section>
</template>
