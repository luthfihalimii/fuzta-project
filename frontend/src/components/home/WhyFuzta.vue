<script setup lang="ts">
const reasons = [
  {
    id: '01',
    title: 'Adonan segar, dipanggang saat dipesan',
    body: 'Tidak disimpan semalaman. Setiap loyang dibuat setelah pesanan masuk, supaya teksturnya masih renyah saat tiba.',
    icon: '🔥',
  },
  {
    id: '02',
    title: 'Bersertifikat halal',
    body: 'Seluruh menu dan bahan baku sudah tersertifikasi. Badge halal bisa dilihat langsung di halaman beranda.',
    icon: '🛡️',
  },
  {
    id: '03',
    title: 'Pesan tanpa antre',
    body: 'Pilih menu, atur topping, dan checkout sendiri. Simpan alamat favorit agar pesanan berikutnya lebih cepat.',
    icon: '⚡',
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
        class="card group relative overflow-hidden p-6 text-center transition duration-300 hover:-translate-y-1 hover:shadow-lift"
      >
        <span class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-emerald-50 text-2xl ring-1 ring-emerald-100 transition duration-300 group-hover:bg-amber-100" aria-hidden="true">
          {{ reason.icon }}
        </span>

        <h3 class="mt-4 font-display text-base font-extrabold leading-snug text-emerald-950" style="font-stretch: 110%">{{ reason.title }}</h3>
        <p class="mt-2 text-sm leading-relaxed text-neutral-600">{{ reason.body }}</p>

        <span class="absolute inset-x-0 bottom-0 h-1 scale-x-0 bg-gradient-to-r from-emerald-600 to-amber-400 transition duration-300 group-hover:scale-x-100" aria-hidden="true" />
      </article>
    </div>
  </section>
</template>
