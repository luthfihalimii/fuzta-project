import { api } from '@/api/client'
import { useMock } from '@/config/env'
import type { CartItem } from '@/stores/cart'
import type {
  ApiCreateOrderResponse,
  ApiOrder,
  ApiOrderSummary,
  ApiPageMeta,
  ApiQuoteOption,
  ApiReorderPreview,
  CreateOrderPayload,
  Order,
  OrderSummary,
  PageMeta,
  PlacedOrder,
  QuoteOption,
} from '@/types/order'
import type { Fulfillment } from '@/types/order'
import { sleep } from './mockUtils'

export function mapQuoteOption(raw: ApiQuoteOption): QuoteOption {
  return {
    courierName: raw.courier_name,
    courierService: raw.courier_service,
    fee: raw.fee,
    etd: raw.etd ?? null,
  }
}

export function mapOrder(raw: ApiOrder): Order {
  return {
    orderNumber: raw.order_number,
    token: raw.token,
    channel: raw.channel,
    status: raw.status,
    paymentStatus: raw.payment_status,
    subtotal: raw.subtotal,
    deliveryFee: raw.delivery_fee,
    total: raw.total,
    customerName: raw.customer_name,
    customerPhone: raw.customer_phone,
    note: raw.note,
    deliveryAddress: raw.delivery_address,
    courierName: raw.courier_name,
    courierService: raw.courier_service,
    deliveryStatus: raw.delivery_status,
    trackingUrl: raw.tracking_url,
    createdAt: raw.created_at,
    items: (raw.items ?? []).map((item) => ({
      productName: item.product_name,
      variantName: item.variant_name,
      quantity: item.quantity,
      unitPrice: item.unit_price,
      lineTotal: item.line_total,
      note: item.note,
      modifiers: (item.modifiers ?? []).map((m) => ({
        name: m.modifier_name,
        priceDelta: m.price_delta,
      })),
    })),
  }
}

function mapSummary(raw: ApiOrderSummary): OrderSummary {
  return {
    orderNumber: raw.order_number,
    token: raw.token,
    createdAt: raw.created_at,
    channel: raw.channel,
    status: raw.status,
    paymentStatus: raw.payment_status,
    deliveryStatus: raw.delivery_status,
    total: raw.total,
  }
}

function mapMeta(raw: ApiPageMeta): PageMeta {
  return {
    currentPage: raw.current_page,
    lastPage: raw.last_page,
    perPage: raw.per_page,
    total: raw.total,
  }
}

export interface QuotePayload {
  branch_id: number
  fulfillment: Fulfillment
  destination_area_id?: string
  items: CreateOrderPayload['items']
}

export interface ReorderPreview {
  branch: ApiReorderPreview['branch']
  originalBranch: ApiReorderPreview['original_branch']
  items: {
    description: string
    currentDescription: string | null
    quantity: number
    previousUnitPrice: number
    unavailableReason: string | null
    current: Omit<CartItem, 'key'> | null
  }[]
}

export const orderService = {
  /** `POST /checkout/quote` — auth opsional, pakai token bila ada. */
  async quote(payload: QuotePayload): Promise<QuoteOption[]> {
    if (useMock) {
      await sleep(600)
      if (payload.fulfillment === 'pickup') {
        return [{ courierName: 'Ambil sendiri', courierService: 'pickup', fee: 0, etd: null }]
      }
      return [
        { courierName: 'Gojek', courierService: 'Instant', fee: 15000, etd: '1 - 2 hours' },
        { courierName: 'JNE', courierService: 'Yes', fee: 21000, etd: '1 - 2 days' },
      ]
    }

    // Ongkir tidak bergantung pada akun, jadi tanpa token: sesi kedaluwarsa tidak boleh menggagalkannya.
    const res = await api.post<{ options: ApiQuoteOption[] }>('/checkout/quote', payload, { auth: false })
    return (res.options ?? []).map(mapQuoteOption)
  },

  /**
   * `POST /orders`. Header `Idempotency-Key` WAJIB.
   * Kunci harus sama saat retry agar backend mengembalikan order yang sama,
   * bukan membuat order baru.
   */
  async createOrder(payload: CreateOrderPayload, idempotencyKey: string): Promise<PlacedOrder> {
    if (useMock) {
      await sleep(1200)
      return {
        orderNumber: `PF-MOCK-${Date.now().toString().slice(-6)}`,
        token: 'mock-token',
        payAtCounter: payload.fulfillment === 'pickup',
        paymentUrl: null,
        paymentExpiresAt: null,
        order: {
          orderNumber: `PF-MOCK-${Date.now().toString().slice(-6)}`,
          token: 'mock-token',
          channel: payload.fulfillment === 'delivery' ? 'delivery' : 'takeaway',
          status: 'queued',
          paymentStatus: 'unpaid',
          subtotal: 0,
          deliveryFee: 0,
          total: 0,
          customerName: payload.customer_name,
          customerPhone: payload.customer_phone,
          note: payload.note ?? null,
          deliveryAddress: payload.delivery_address ?? null,
          courierName: payload.courier_name ?? null,
          courierService: payload.courier_service ?? null,
          deliveryStatus: null,
          trackingUrl: null,
          createdAt: new Date().toISOString(),
          items: [],
        },
      }
    }

    const res = await api.post<ApiCreateOrderResponse>('/orders', payload, {
      headers: { 'Idempotency-Key': idempotencyKey },
    })

    return {
      orderNumber: res.order.order_number,
      token: res.token,
      payAtCounter: res.pay_at_counter === true,
      paymentUrl: res.payment_url ?? null,
      paymentExpiresAt: res.payment_expires_at ?? null,
      order: mapOrder(res.order),
    }
  },

  /** `GET /orders/{token}` — publik, tanpa auth. */
  async getOrder(token: string): Promise<Order> {
    if (useMock) {
      await sleep(300)
      throw new Error('Lacak pesanan tidak tersedia di mode demo.')
    }
    const res = await api.get<{ order: ApiOrder }>(`/orders/${encodeURIComponent(token)}`)
    return mapOrder(res.order)
  },

  /** `GET /me/orders` — butuh bearer. 10 per halaman. */
  async history(page = 1): Promise<{ orders: OrderSummary[]; meta: PageMeta }> {
    if (useMock) {
      await sleep(300)
      return { orders: [], meta: { currentPage: 1, lastPage: 1, perPage: 10, total: 0 } }
    }
    const res = await api.get<{ orders: ApiOrderSummary[]; meta: ApiPageMeta }>('/me/orders', {
      query: { page },
    })
    return {
      orders: (res.orders ?? []).map(mapSummary),
      meta: mapMeta(res.meta),
    }
  },

  async previewReorder(token: string, branchId: string): Promise<ReorderPreview> {
    const res = await api.get<ApiReorderPreview>(`/me/orders/${encodeURIComponent(token)}/reorder`, {
      query: { branch_id: branchId },
    })

    return {
      branch: res.branch,
      originalBranch: res.original_branch,
      items: res.items.map((row) => {
        const item = row.current
        return {
          description: [row.product_name, row.variant_name, ...row.modifier_names].filter(Boolean).join(' · '),
          currentDescription: item && [item.product_name, item.variant_name, ...item.modifiers.map((modifier) => modifier.modifier_name)].filter(Boolean).join(' · '),
          quantity: row.quantity,
          previousUnitPrice: row.previous_unit_price,
          unavailableReason: row.unavailable_reason,
          current: item && {
            productId: String(item.product_id),
            variantId: item.variant_id === null ? null : String(item.variant_id),
            variantName: item.variant_name,
            modifiers: item.modifiers.map((modifier) => ({
              id: String(modifier.modifier_id),
              name: modifier.modifier_name,
              priceDelta: modifier.price_delta,
            })),
            name: item.product_name,
            imageUrl: item.image_url,
            price: item.unit_price,
            quantity: item.quantity,
          },
        }
      }),
    }
  },
}
