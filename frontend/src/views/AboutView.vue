<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useBranchStore } from '@/stores/branch'
import { aboutPhotoUrl, pillars } from '@/data/about'
import halal from '@/assets/logo-halal.png'

const branch = useBranchStore()

onMounted(() => {
  document.title = 'Tentang Kami – Fuzta Pizza'
  branch.load().catch(() => undefined)
})

/** Angka diambil dari data cabang asli; tidak ada angka karangan. */
const stats = computed(() => {
  const list = branch.branches
  const items: { value: string; label: string }[] = []
  if (list.length > 0) items.push({ value: String(list.length), label: 'Cabang' })
  const first = list[0]
  if (first) items.push({ value: `${first.opensAt}–${first.closesAt}`, label: 'Jam buka (WIB)' })
  items.push({ value: '100%', label: 'Menu halal' })
  return items
})
</script>

<template>
  <div>
    <!-- ===== Pembuka ===== -->
    <section class="relative overflow-hidden bg-basil-glow text-white">
      <div class="pointer-events-none absolute inset-0 bg-grain opacity-60" aria-hidden="true" />
      <div class="container-page relative py-14 sm:py-20">
        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-amber-300">Dipanggang segar setiap hari</p>
        <h1 class="mt-6 max-w-3xl font-display text-[2rem] font-extrabold leading-[1.08] sm:text-5xl lg:text-6xl">
          Tentang Fuzta Pizza
        </h1>
        <p class="mt-5 max-w-xl text-[15px] font-medium leading-[1.75] text-white/85">
          Pizza halal dengan adonan segar, dibuat dengan tangan, dan diantar selagi panas.
        </p>
      </div>
    </section>

    <!-- ===== Editorial: foto kiri, cerita + pilar kanan ===== -->
    <section class="container-page py-12 sm:py-20" aria-labelledby="about-story">
      <div class="grid items-start gap-10 lg:gap-16" :class="aboutPhotoUrl ? 'lg:grid-cols-2' : 'mx-auto max-w-3xl'">
        <!-- Foto -->
        <figure v-if="aboutPhotoUrl" class="relative lg:sticky lg:top-28">
          <div class="overflow-hidden rounded-2xl bg-crust ring-1 ring-black/[0.06]">
            <img
              :src="aboutPhotoUrl"
              alt="Pizzaiolo Fuzta Pizza menguleni adonan"
              class="aspect-[4/5] w-full object-cover"
              loading="lazy"
            />
          </div>
          <figcaption class="absolute -bottom-4 left-5 flex items-center gap-3 rounded-full bg-white py-2 pl-2 pr-5 shadow-soft ring-1 ring-black/[0.06]">
            <img :src="halal" alt="" class="h-9 w-auto" />
            <span class="text-xs font-bold text-emerald-950">Bersertifikat Halal Indonesia</span>
          </figcaption>
        </figure>

        <!-- Narasi + pilar -->
        <div class="min-w-0 pt-2 lg:pt-0">
          <h2 id="about-story" class="font-display text-[2rem] font-extrabold leading-[1.1] text-emerald-950 sm:text-4xl">
            Pizza yang dibuat untuk dinikmati, bukan sekadar dikirim
          </h2>
          <div class="mt-5 grid max-w-prose gap-4 text-[15px] font-medium leading-[1.8] text-neutral-600">
            <p>
              Kami percaya pizza enak dimulai dari hal sederhana: adonan segar, keju yang tepat, dan tangan
              yang sabar. Karena itu setiap loyang dibuat setelah pesanan masuk, bukan disiapkan dari kemarin.
            </p>
            <p>
              Dari loyang klasik sampai varian keju berlapis, semua menu Fuzta Pizza bersertifikat halal,
              sehingga Anda dan keluarga bisa makan dengan tenang.
            </p>
          </div>

          <div v-if="!aboutPhotoUrl" class="mt-6 inline-flex items-center gap-3 rounded-full bg-white py-2 pl-2 pr-5 ring-1 ring-black/[0.08]">
            <img :src="halal" alt="" class="h-9 w-auto" />
            <span class="text-xs font-bold text-emerald-950">Bersertifikat Halal Indonesia</span>
          </div>

          <ol class="mt-10 border-t border-black/10">
            <li
              v-for="(pillar, i) in pillars"
              :key="pillar.id"
              class="flex gap-5 border-b border-black/10 py-5"
            >
              <span class="w-8 shrink-0 font-figure text-sm font-bold tabular-nums text-emerald-700">{{ String(i + 1).padStart(2, '0') }}</span>
              <div>
                <h3 class="font-display text-base font-extrabold text-emerald-950">{{ pillar.title }}</h3>
                <p class="mt-1 text-sm font-medium leading-relaxed text-neutral-600">{{ pillar.body }}</p>
              </div>
            </li>
          </ol>
        </div>
      </div>
    </section>

    <!-- ===== Angka ===== -->
    <section v-if="stats.length > 0" class="container-page pb-12 sm:pb-20" aria-label="Fuzta Pizza dalam angka">
      <dl class="grid divide-y divide-black/[0.08] rounded-card bg-white shadow-soft ring-1 ring-black/[0.06] sm:grid-cols-3 sm:divide-x sm:divide-y-0">
        <div v-for="stat in stats" :key="stat.label" class="px-6 py-6 text-center">
          <dd class="font-figure text-2xl font-bold tabular-nums text-emerald-800 sm:text-3xl">{{ stat.value }}</dd>
          <dt class="mt-1 text-xs font-semibold text-neutral-500">{{ stat.label }}</dt>
        </div>
      </dl>
    </section>

    <!-- ===== CTA ===== -->
    <section class="container-page pb-20">
      <div class="relative overflow-hidden rounded-card-lg bg-amber-glow p-8 text-emerald-950 shadow-soft sm:p-12">
        <div class="pointer-events-none absolute inset-0 bg-grain opacity-50" aria-hidden="true" />
        <div class="relative flex flex-col items-start justify-between gap-6 sm:flex-row sm:items-center">
          <h2 class="max-w-md font-display text-3xl font-extrabold leading-[1.1] sm:text-4xl">
            Lapar? Pizza hangat tinggal satu klik.
          </h2>
          <RouterLink :to="{ name: 'menu' }" class="btn-primary shrink-0 px-8 py-4 text-base">Lihat menu</RouterLink>
        </div>
      </div>
    </section>
  </div>
</template>

