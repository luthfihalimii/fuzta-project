<script setup lang="ts">
import { useMock } from '@/config/env'
</script>

<template>
  <p
    v-if="useMock"
    class="flex items-center justify-center gap-2 bg-amber-300 py-1.5 text-center text-[11px] font-bold uppercase tracking-wide text-emerald-950"
    role="status"
  >
    <span class="h-1.5 w-1.5 rounded-full bg-emerald-900" aria-hidden="true" />
    Mode demo — memakai data dummy
  </p>
</template>
