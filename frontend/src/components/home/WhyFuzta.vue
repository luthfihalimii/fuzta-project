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
    <div class="mb-8 max-w-xl">
      <p class="eyebrow">Kenapa Fuzta</p>
      <h2 class="section-title mt-1">Tiga alasan</h2>
      <p class="lede mt-3">Bukan sekadar pizza. Ini soal konsistensi rasa dan kemudahan pesan.</p>
    </div>

    <div class="grid gap-4 md:grid-cols-3">
      <article
        v-for="reason in reasons"
        :key="reason.id"
        class="card group relative overflow-hidden p-6 transition duration-300 hover:-translate-y-1 hover:shadow-lift"
      >
        <div class="flex items-start justify-between gap-3">
          <span class="font-display text-5xl font-extrabold leading-none tracking-[-0.04em] text-emerald-100 transition duration-300 group-hover:text-emerald-200">
            {{ reason.id }}
          </span>
          <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-cream text-lg ring-1 ring-black/[0.05]" aria-hidden="true">
            {{ reason.icon }}
          </span>
        </div>

        <h3 class="mt-4 text-base font-extrabold leading-snug text-emerald-950">{{ reason.title }}</h3>
        <p class="mt-2 text-sm leading-relaxed text-neutral-600">{{ reason.body }}</p>

        <span class="absolute inset-x-0 bottom-0 h-1 scale-x-0 bg-gradient-to-r from-emerald-600 to-amber-400 transition duration-300 group-hover:scale-x-100" aria-hidden="true" />
      </article>
    </div>
  </section>
</template>
