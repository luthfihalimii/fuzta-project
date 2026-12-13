<script setup lang="ts">
import HeroSection from '@/components/home/HeroSection.vue'
import BestSeller from '@/components/home/BestSeller.vue'
import HowToOrder from '@/components/home/HowToOrder.vue'
import WhyFuzta from '@/components/home/WhyFuzta.vue'
import SocialCta from '@/components/home/SocialCta.vue'
</script>

<template>
  <!--
    Beranda dipendekkan agar pembeli cepat sampai ke menu:
    hero → menu terlaris (bisa langsung tambah) → cara pesan → keunggulan → CTA.
    PromoGrid, GuaranteeSection, dan Testimonials masih ada di folder components/home
    (isinya masih contoh); pasang kembali bila datanya sudah nyata.
  -->
  <HeroSection />
  <BestSeller />
  <HowToOrder />
  <WhyFuzta />
  <SocialCta />
</template>
