<template>
  <section class="container-page grid min-h-[65vh] place-items-center py-16 text-center">
    <div class="max-w-md">
      <div class="mx-auto grid h-24 w-24 place-items-center rounded-full bg-gradient-to-br from-amber-100 to-crust text-5xl ring-1 ring-black/[0.05]" aria-hidden="true">
        🍕
      </div>
      <p class="eyebrow mt-6">Error 404</p>
      <h1 class="page-title mt-1.5">Halaman tidak ditemukan</h1>
      <p class="lede mx-auto mt-2 max-w-sm">Sepertinya potongan pizza ini sudah habis. Yuk kembali ke menu utama.</p>
      <div class="mt-7 flex flex-wrap items-center justify-center gap-2">
        <RouterLink :to="{ name: 'home' }" class="btn-primary">Kembali ke beranda</RouterLink>
        <RouterLink :to="{ name: 'menu' }" class="btn-ghost">Lihat menu</RouterLink>
      </div>
    </div>
  </section>
</template>
