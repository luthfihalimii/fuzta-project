<script setup lang="ts">
import { useToastStore } from '@/stores/toast'

const toastStore = useToastStore()
</script>

<template>
  <div class="pointer-events-none fixed inset-x-4 bottom-4 z-50 flex justify-end sm:inset-x-auto sm:right-4">
    <TransitionGroup
      tag="ul"
      aria-live="polite"
      class="relative grid w-full gap-2 sm:w-80"
      enter-active-class="transition duration-300 ease-out motion-reduce:transition-none"
      enter-from-class="translate-x-full opacity-0 sm:translate-x-8"
      enter-to-class="translate-x-0 opacity-100"
      leave-active-class="absolute w-full transition duration-200 ease-in motion-reduce:transition-none"
      leave-from-class="translate-x-0 opacity-100"
      leave-to-class="translate-x-full opacity-0 sm:translate-x-8"
      move-class="transition duration-300 ease-out motion-reduce:transition-none"
    >
      <li
        v-for="toast in toastStore.toasts"
        :key="toast.id"
        class="pointer-events-auto flex items-start gap-3 rounded-2xl bg-emerald-950 p-3.5 pr-2 text-white shadow-lift ring-1 ring-white/10"
        @mouseenter="toastStore.pause(toast.id)"
        @mouseleave="toastStore.resume(toast.id)"
        @focusin="toastStore.pause(toast.id)"
        @focusout="toastStore.resume(toast.id)"
      >
        <span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full bg-emerald-500" aria-hidden="true">
          <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
            <path d="M5 12.5l4.5 4.5L19 7.5" />
          </svg>
        </span>

        <div class="min-w-0 flex-1 text-sm">
          <p class="leading-snug">
            {{ toast.message }}
            <span v-if="toast.count > 1" class="ml-1 rounded-full bg-amber-400 px-1.5 py-0.5 text-[11px] font-extrabold text-emerald-950">×{{ toast.count }}</span>
          </p>
          <RouterLink
            v-if="toast.action"
            :to="toast.action.to"
            class="mt-1.5 inline-block text-xs font-bold text-amber-300 underline-offset-2 hover:underline"
            @click="toastStore.dismiss(toast.id)"
          >
            {{ toast.action.label }}
          </RouterLink>
        </div>

        <button
          type="button"
          class="grid h-7 w-7 shrink-0 place-items-center rounded-full text-white/60 transition hover:bg-white/10 hover:text-white"
          aria-label="Tutup notifikasi"
          @click="toastStore.dismiss(toast.id)"
        >
          <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
            <path d="M6 6l12 12M18 6L6 18" />
          </svg>
        </button>
      </li>
    </TransitionGroup>
  </div>
</template>
