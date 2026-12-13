<script setup lang="ts">
interface Testimonial { id: string; name: string; text: string; date: string; rating: number }

// TODO: ganti dengan ulasan asli pelanggan (data contoh)
const testimonials: Testimonial[] = [
  { id: 't1', name: 'Martin Boutry', text: 'Pizzanya panas, kejunya melimpah, dan sampai lebih cepat dari perkiraan.', date: '2 hari lalu', rating: 5 },
  { id: 't2', name: 'Theo Champion', text: 'Fitur bikin pizza sendiri seru, tinggal pilih roti, dasar, dan topping.', date: '1 minggu lalu', rating: 5 },
  { id: 't3', name: 'Agnes Repe', text: 'Promo beli 3 gratis 1 setiap Selasa bikin hemat untuk makan bareng keluarga.', date: '2 minggu lalu', rating: 4 },
]

const initials = (name: string): string => name.split(' ').map((w) => w[0]).join('').slice(0, 2)
</script>

<template>
  <section class="container-page py-20">
    <div class="text-center">
      <p class="eyebrow">Kata mereka</p>
      <h2 class="section-title mt-1">Kata Pelanggan</h2>
      <p class="lede mx-auto mt-2 max-w-md">Ulasan dari pelanggan yang sudah mencoba.</p>
    </div>

    <ul class="mt-10 grid gap-4 md:grid-cols-3">
      <li
        v-for="t in testimonials"
        :key="t.id"
        class="card flex flex-col gap-3 p-5 transition duration-300 hover:-translate-y-1 hover:shadow-lift"
      >
        <div class="flex items-center gap-3">
          <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-emerald-800 text-xs font-bold text-white" aria-hidden="true">
            {{ initials(t.name) }}
          </span>
          <div class="min-w-0">
            <p class="truncate text-sm font-bold text-emerald-950">{{ t.name }}</p>
            <p class="text-[11px] text-neutral-400">{{ t.date }}</p>
          </div>
        </div>

        <p class="flex gap-0.5 text-amber-500" :aria-label="`${t.rating} dari 5 bintang`">
          <svg
            v-for="star in 5"
            :key="star"
            class="h-3.5 w-3.5"
            :class="star <= t.rating ? 'fill-current' : 'fill-neutral-200'"
            viewBox="0 0 20 20"
            aria-hidden="true"
          >
            <path d="M10 1.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L10 14.9l-5.2 2.7 1-5.8L1.5 7.7l5.9-.9z" />
          </svg>
        </p>

        <p class="text-sm leading-relaxed text-neutral-700">“{{ t.text }}”</p>
      </li>
    </ul>
  </section>
</template>
