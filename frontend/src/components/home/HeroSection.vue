<template>
  <section class="bg-cream">
    <div class="container-page py-7 sm:flex sm:items-center sm:justify-between sm:gap-6 sm:py-10">
      <div>
        <h1 class="section-title">Pizza Fruzta</h1>
        <p class="mt-2 text-sm text-neutral-600">Pizza halal, dipanggang saat dipesan.</p>
      </div>
      <RouterLink :to="{ name: 'menu' }" class="btn-primary mt-4 sm:mt-0">
        Lihat menu
      </RouterLink>
    </div>
  </section>
</template>
