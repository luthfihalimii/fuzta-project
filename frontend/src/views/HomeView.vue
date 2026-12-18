<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { productService } from '@/services/productService'
import type { Product } from '@/types/product'
import { useBranchStore } from '@/stores/branch'
import HeroSection from '@/components/home/HeroSection.vue'
import BestSeller from '@/components/home/BestSeller.vue'
import HowToOrder from '@/components/home/HowToOrder.vue'
import WhyFuzta from '@/components/home/WhyFuzta.vue'
import SocialCta from '@/components/home/SocialCta.vue'

const branch = useBranchStore()
const products = ref<Product[]>([])
const loading = ref(true)
const error = ref<string | null>(null)

onMounted(() => void branch.load())
watch(() => branch.selected?.id, async (id, _, onCleanup) => {
  products.value = []
  error.value = null
  loading.value = !!id
  if (!id) return

  let active = true
  onCleanup(() => { active = false })
  try {
    const result = await productService.getProducts(id)
    if (active) products.value = result
  } catch (e) {
    if (active) error.value = e instanceof Error ? e.message : 'Gagal memuat menu.'
  } finally {
    if (active) loading.value = false
  }
}, { immediate: true })
</script>

<template>
  <HeroSection :products="products" :loading="loading || branch.loading" />
  <BestSeller :products="products.slice(0, 4)" :loading="loading || branch.loading" :error="error" />
  <HowToOrder />
  <WhyFuzta />
  <SocialCta />
</template>
