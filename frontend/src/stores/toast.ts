import { ref } from 'vue'
import { defineStore } from 'pinia'
import type { RouteLocationRaw } from 'vue-router'

export interface ToastAction {
  label: string
  to: RouteLocationRaw
}

export interface Toast {
  id: number
  key?: string
  message: string
  count: number
  action?: ToastAction
}

interface PushOptions {
  /** Toast dengan key sama tidak ditumpuk, tapi dihitung ulang (×2, ×3, ...) */
  key?: string
  duration?: number
  action?: ToastAction
}

const DEFAULT_DURATION = 3000
const MAX_VISIBLE = 4

export const useToastStore = defineStore('toast', () => {
  const toasts = ref<Toast[]>([])

  const timers = new Map<number, ReturnType<typeof setTimeout>>()
  const durations = new Map<number, number>()
  let nextId = 1

  function schedule(id: number): void {
    clearTimeout(timers.get(id))
    timers.set(id, setTimeout(() => dismiss(id), durations.get(id) ?? DEFAULT_DURATION))
  }

  function push(message: string, options: PushOptions = {}): number {
    const existing = options.key ? toasts.value.find((t) => t.key === options.key) : undefined

    if (existing) {
      existing.count += 1
      existing.message = message
      schedule(existing.id)
      return existing.id
    }

    const id = nextId++
    toasts.value.push({ id, key: options.key, message, count: 1, action: options.action })
    durations.set(id, options.duration ?? DEFAULT_DURATION)
    schedule(id)

    while (toasts.value.length > MAX_VISIBLE) dismiss(toasts.value[0].id)
    return id
  }

  function dismiss(id: number): void {
    clearTimeout(timers.get(id))
    timers.delete(id)
    durations.delete(id)
    toasts.value = toasts.value.filter((t) => t.id !== id)
  }

  function pause(id: number): void {
    clearTimeout(timers.get(id))
  }

  function resume(id: number): void {
    if (toasts.value.some((t) => t.id === id)) schedule(id)
  }

  return { toasts, push, dismiss, pause, resume }
})
