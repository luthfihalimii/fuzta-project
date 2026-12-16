import { computed, ref, watch } from 'vue'
import { defineStore } from 'pinia'
import type { Product, ProductModifier, ProductVariant } from '@/types/product'

export interface CartModifier {
  id: string
  name: string
  priceDelta: number
}

export interface CartItem {
  /**
   * Kunci baris: `${productId}:${variantId}:${modifierIdsTerurut}`.
   * Produk sama dengan varian/topping berbeda = baris berbeda.
   */
  key: string
  productId: string
  variantId: string | null
  variantName: string | null
  modifiers: CartModifier[]
  name: string
  /** Harga satuan final: harga varian + total price_delta modifier. */
  price: number
  imageUrl: string | null
  quantity: number
}

const STORAGE_KEY = 'pf_cart'

const lineKey = (
  productId: string,
  variantId: string | null,
  modifiers: CartModifier[],
): string => {
  const ids = modifiers.map((m) => m.id).sort().join('+')
  return `${productId}:${variantId ?? ''}:${ids}`
}

/** Baris lama dari versi sebelumnya dilewati bila bentuknya tidak cocok. */
function loadItems(): CartItem[] {
  try {
    const raw = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '[]') as unknown
    if (!Array.isArray(raw)) return []

    return raw
      .filter(
        (item): item is CartItem =>
          typeof item === 'object' &&
          item !== null &&
          typeof (item as CartItem).key === 'string' &&
          typeof (item as CartItem).productId === 'string' &&
          typeof (item as CartItem).price === 'number' &&
          typeof (item as CartItem).quantity === 'number',
      )
      .map((item) => ({
        ...item,
        // Baris dari versi tanpa topping belum punya field ini.
        modifiers: Array.isArray(item.modifiers) ? item.modifiers : [],
      }))
  } catch {
    return []
  }
}

export const useCartStore = defineStore('cart', () => {
  const items = ref<CartItem[]>(loadItems())

  const totalQuantity = computed(() => items.value.reduce((n, i) => n + i.quantity, 0))
  const subtotal = computed(() => items.value.reduce((s, i) => s + i.price * i.quantity, 0))

  /**
   * `variant` wajib untuk produk yang punya varian aktif — backend menolak
   * checkout tanpa `variant_id` ("Pilih varian produk ini.").
   * `modifiers` opsional; harganya ditambahkan ke harga satuan.
   */
  function addToCart(
    product: Product,
    variant?: ProductVariant,
    modifiers: ProductModifier[] = [],
    quantity = 1,
  ): void {
    const activeVariants = product.variants ?? []
    if (activeVariants.length > 0 && !variant) return

    const variantId = variant?.id ?? null
    const chosen: CartModifier[] = modifiers.map((m) => ({
      id: m.id,
      name: m.name,
      priceDelta: m.priceDelta,
    }))

    const key = lineKey(product.id, variantId, chosen)
    const unitPrice =
      (variant?.price ?? product.price) + chosen.reduce((sum, m) => sum + m.priceDelta, 0)

    const found = items.value.find((i) => i.key === key)
    if (found) {
      found.quantity = Math.min(found.quantity + quantity, 99)
      return
    }

    items.value.push({
      key,
      productId: product.id,
      variantId,
      variantName: variant?.name ?? null,
      modifiers: chosen,
      name: product.name,
      price: unitPrice,
      imageUrl: product.imageUrl,
      quantity: Math.min(Math.max(quantity, 1), 99),
    })
  }

  function removeFromCart(key: string): void {
    items.value = items.value.filter((i) => i.key !== key)
  }

  function addReorder(lines: Omit<CartItem, 'key'>[]): boolean {
    const merged = new Map(items.value.map((item) => [item.key, item]))
    for (const line of lines) {
      const key = lineKey(line.productId, line.variantId, line.modifiers)
      const quantity = (merged.get(key)?.quantity ?? 0) + line.quantity
      if (quantity > 99) return false
      merged.set(key, { ...line, key, quantity })
    }
    if (merged.size > 100) return false

    items.value = [...merged.values()]
    return true
  }

  function updateQuantity(key: string, quantity: number): void {
    if (quantity < 1) return removeFromCart(key)
    const found = items.value.find((i) => i.key === key)
    if (found) found.quantity = Math.min(quantity, 99)
  }

  function clearCart(): void {
    items.value = []
  }

  /** Total kuantitas untuk satu produk (semua varian/topping), dipakai badge di kartu. */
  function quantityOf(productId: string): number {
    return items.value
      .filter((i) => i.productId === productId)
      .reduce((n, i) => n + i.quantity, 0)
  }

  watch(items, (value) => localStorage.setItem(STORAGE_KEY, JSON.stringify(value)), { deep: true })

  return { items, totalQuantity, subtotal, addToCart, addReorder, removeFromCart, updateQuantity, clearCart, quantityOf }
})
