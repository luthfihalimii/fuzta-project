<script setup lang="ts">
withDefaults(
  defineProps<{
    eyebrow?: string
    title: string
    subtitle?: string
    align?: 'left' | 'center'
  }>(),
  { align: 'center' },
)
</script>

<template>
  <div class="mb-8" :class="align === 'center' ? 'text-center' : 'text-left'">
    <p v-if="eyebrow" class="eyebrow">{{ eyebrow }}</p>
    <h1 class="page-title mt-1.5">{{ title }}</h1>
    <p v-if="subtitle" class="lede mt-2" :class="align === 'center' ? 'mx-auto max-w-xl' : 'max-w-xl'">{{ subtitle }}</p>
    <div v-if="$slots.actions" class="mt-5 flex flex-wrap items-center gap-2" :class="align === 'center' ? 'justify-center' : 'justify-start'">
      <slot name="actions" />
    </div>
  </div>
</template>
