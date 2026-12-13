import { ref } from 'vue'
import { defineStore } from 'pinia'
import type { CreateOrderPayload, PlacedOrder } from '@/types/order'

const STORAGE_KEY = 'pf_last_order'
const TOKEN_KEY = 'pf_last_token'
const PENDING_KEY = 'pf_pending_checkouts'
const INVOICE_KEY = 'pf_invoice_checkouts'

interface CheckoutAttempt {
  key: string
  customerId: string | null
  payload: CreateOrderPayload
  token?: string
}

/**
 * Pesanan terakhir disimpan di sessionStorage supaya halaman status tetap
 * bisa dibuka setelah refresh (berisi tautan bayar, jadi sengaja tidak permanen).
 */
function load<T>(key: string): T | null {
  try {
    const raw = sessionStorage.getItem(key)
    return raw ? (JSON.parse(raw) as T) : null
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
  const lastOrder = ref(load<PlacedOrder>(STORAGE_KEY))
  const pendingCheckouts = ref(load<Record<string, CheckoutAttempt>>(PENDING_KEY) ?? {})
  const invoiceCheckouts = ref(load<Record<string, CheckoutAttempt>>(INVOICE_KEY) ?? {})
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

  function ownerKey(customerId: string | null): string {
    return customerId === null ? 'guest' : `account:${customerId}`
  }

  function pendingCheckout(customerId: string | null): CheckoutAttempt | null {
    return pendingCheckouts.value[ownerKey(customerId)] ?? null
  }

  function setPendingCheckout(customerId: string | null, attempt: CheckoutAttempt | null): void {
    const key = ownerKey(customerId)
    if (attempt) pendingCheckouts.value[key] = attempt
    else delete pendingCheckouts.value[key]

    try {
      sessionStorage.setItem(PENDING_KEY, JSON.stringify(pendingCheckouts.value))
    } catch {
      // Akses penyimpanan bisa diblokir di browser bersama.
    }
  }

  function invoiceCheckout(token: string, customerId: string | null): CheckoutAttempt | null {
    const attempt = invoiceCheckouts.value[token]
    return attempt?.customerId === customerId ? attempt : null
  }

  function setInvoiceCheckout(token: string, attempt: CheckoutAttempt | null): void {
    if (attempt) invoiceCheckouts.value[token] = { ...attempt, token }
    else delete invoiceCheckouts.value[token]
    try {
      sessionStorage.setItem(INVOICE_KEY, JSON.stringify(invoiceCheckouts.value))
    } catch {
      // Penyimpanan browser opsional. Pemulihan tetap tersedia pada halaman aktif.
    }
  }

  return {
    lastOrder, lastToken, pendingCheckout, setLastOrder, clearLastOrder,
    setPendingCheckout, invoiceCheckout, setInvoiceCheckout,
  }
})
