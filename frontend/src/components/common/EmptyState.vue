<script setup lang="ts">
withDefaults(
  defineProps<{
    emoji?: string
    title: string
    description?: string
  }>(),
  { emoji: '🍕' },
)
</script>

<template>
  <div class="card mx-auto max-w-md px-6 py-12 text-center">
    <div class="mx-auto grid h-20 w-20 place-items-center rounded-full bg-gradient-to-br from-amber-100 to-crust text-4xl ring-1 ring-black/[0.05]" aria-hidden="true">
      {{ emoji }}
    </div>
    <h2 class="mt-5 text-lg font-extrabold text-emerald-950">{{ title }}</h2>
    <p v-if="description" class="lede mx-auto mt-2 max-w-xs">{{ description }}</p>
    <div v-if="$slots.default" class="mt-6 flex flex-wrap items-center justify-center gap-2">
      <slot />
    </div>
  </div>
</template>
