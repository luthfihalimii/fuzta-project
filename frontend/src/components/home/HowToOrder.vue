<script setup lang="ts">
const steps = [
  {
    id: '01',
    title: 'Pilih menu',
    body: 'Ketuk Tambah pada pizza favoritmu. Kalau ada pilihan ukuran atau topping, pilih langsung di situ.',
  },
  {
    id: '02',
    title: 'Isi nama & nomor HP',
    body: 'Tanpa daftar akun. Pilih ambil sendiri atau diantar, lalu isi data singkat.',
  },
  {
    id: '03',
    title: 'Bayar & pantau',
    body: 'Buat pesanan, bayar, lalu pantau statusnya lewat tautan yang bisa kamu simpan.',
  },
]
</script>

<template>
  <section id="cara-pesan" class="container-page scroll-mt-24 pb-20">
    <div class="section-head">
      <p class="eyebrow">Cara pesan</p>
      <h2 class="section-title mt-2">Tiga langkah</h2>
    </div>

    <!-- Daftar bernomor: kotak angka hijau + judul + isi, seperti bagian "Catering Service" pada referensi. -->
    <ol class="grid gap-4 sm:grid-cols-3">
      <li
        v-for="step in steps"
        :key="step.id"
        class="group flex gap-4 rounded-card bg-white p-5 shadow-soft ring-1 ring-black/[0.06] transition duration-300 hover:-translate-y-1 hover:shadow-lift sm:flex-col sm:p-6"
      >
        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-emerald-800 font-display text-lg font-extrabold text-white shadow-soft transition duration-300 group-hover:bg-emerald-700">
          {{ step.id.replace(/^0/, '') }}
        </span>
        <div>
          <h3 class="font-display text-base font-extrabold text-emerald-950" style="font-stretch: 110%">{{ step.title }}</h3>
          <p class="mt-1.5 text-sm leading-relaxed text-neutral-600">{{ step.body }}</p>
        </div>
      </li>
    </ol>

    <div class="mt-8 text-center">
      <RouterLink :to="{ name: 'menu' }" class="btn-primary">
        Mulai pesan
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M5 12h14M13 6l6 6-6 6" />
        </svg>
      </RouterLink>
    </div>
  </section>
</template>
