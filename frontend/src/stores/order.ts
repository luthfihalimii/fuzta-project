import { ref } from 'vue'
import { defineStore } from 'pinia'
import type { PlacedOrder } from '@/types/order'

const STORAGE_KEY = 'pf_last_order'
const TOKEN_KEY = 'pf_last_token'

/**
 * Pesanan terakhir disimpan di sessionStorage supaya halaman status tetap
 * bisa dibuka setelah refresh (berisi tautan bayar, jadi sengaja tidak permanen).
 */
function load(): PlacedOrder | null {
  try {
    const raw = sessionStorage.getItem(STORAGE_KEY)
    return raw ? (JSON.parse(raw) as PlacedOrder) : null
  } catch {
    return null
  }
}

/** Hanya token (tautan lacak publik) yang disimpan permanen di perangkat. */
function loadToken(): string | null {
  try {
    return localStorage.getItem(TOKEN_KEY)
  } catch {
    return null
  }
}

export const useOrderStore = defineStore('order', () => {
  const lastOrder = ref<PlacedOrder | null>(load())
  /** Token pesanan terakhir, bertahan walau browser ditutup. Dipakai tab "Lacak pesanan". */
  const lastToken = ref<string | null>(lastOrder.value?.token ?? loadToken())

  function setLastOrder(order: PlacedOrder): void {
    lastOrder.value = order
    lastToken.value = order.token
    try {
      sessionStorage.setItem(STORAGE_KEY, JSON.stringify(order))
    } catch {
      // sessionStorage penuh/diblokir: tidak fatal, cukup in-memory.
    }
    try {
      localStorage.setItem(TOKEN_KEY, order.token)
    } catch {
      // diblokir: tab lacak hanya berlaku selama sesi.
    }
  }

  function clearLastOrder(): void {
    lastOrder.value = null
    lastToken.value = null
    sessionStorage.removeItem(STORAGE_KEY)
    try {
      localStorage.removeItem(TOKEN_KEY)
    } catch {
      // abaikan
    }
  }

  return { lastOrder, lastToken, setLastOrder, clearLastOrder }
})
