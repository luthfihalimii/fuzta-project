<script setup lang="ts">
const reasons = [
  {
    id: '01',
    title: 'Adonan segar, dipanggang saat dipesan',
    body: 'Tidak disimpan semalaman. Setiap loyang dibuat setelah pesanan masuk, supaya teksturnya masih renyah saat tiba.',
  },
  {
    id: '02',
    title: 'Bersertifikat halal',
    body: 'Seluruh menu dan bahan baku sudah tersertifikasi. Badge halal bisa dilihat langsung di halaman beranda.',
  },
  {
    id: '03',
    title: 'Pesan tanpa antre',
    body: 'Pilih menu, atur topping, dan checkout sendiri. Simpan alamat favorit agar pesanan berikutnya lebih cepat.',
  },
]
</script>

<template>
  <section class="container-page pb-20">
    <div class="section-head">
      <p class="eyebrow">Kenapa Fuzta</p>
      <h2 class="section-title mt-2">Tiga alasan</h2>
      <p class="lede mt-3">Bukan sekadar pizza. Ini soal konsistensi rasa dan kemudahan pesan.</p>
    </div>

    <div class="grid gap-5 md:grid-cols-3">
      <article
        v-for="reason in reasons"
        :key="reason.id"
        class="card p-6"
      >
        <p class="font-figure text-sm font-bold tabular-nums text-emerald-700" aria-hidden="true">{{ reason.id }}</p>

        <h3 class="mt-3 font-display text-base font-extrabold leading-snug text-emerald-950" style="font-stretch: 110%">{{ reason.title }}</h3>
        <p class="mt-2 text-sm leading-relaxed text-neutral-600">{{ reason.body }}</p>
      </article>
    </div>
  </section>
</template>
