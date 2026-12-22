/**
 * Bentuk data pesanan.
 *
 * Sumber bentuk Api: `CustomerOrderPayload`, `CustomerOrderSummaryPayload`,
 * `QuoteDelivery` (lihat docs/API_DOCUMENTATION.md §D.5–D.6, §H).
 */

export type Fulfillment = 'pickup' | 'delivery'

export type OrderStatus = 'queued' | 'accepted' | 'preparing' | 'ready' | 'completed' | 'cancelled'
export type PaymentStatus = 'unpaid' | 'pending' | 'paid' | 'voided'

/* ---------- apa adanya dari backend ---------- */

export interface ApiQuoteOption {
  courier_name: string
  courier_service: string
  fee: number
  etd: string | null
}

export interface ApiOrderItem {
  product_name: string
  variant_name: string | null
  quantity: number
  unit_price: number
  line_total: number
  note: string | null
  modifiers: { modifier_name: string; price_delta: number }[]
}

export interface ApiOrder {
  order_number: string
  branch_id: number
  token: string
  channel: 'takeaway' | 'delivery'
  status: OrderStatus
  payment_status: PaymentStatus
  subtotal: number
  delivery_fee: number
  total: number
  customer_name: string
  customer_phone: string
  note: string | null
  delivery_address: string | null
  courier_name: string | null
  courier_service: string | null
  delivery_status: string | null
  tracking_url: string | null
  created_at: string | null
  items: ApiOrderItem[]
}

export interface ApiCreateOrderResponse {
  pay_at_counter?: boolean
  order: ApiOrder
  token: string
  payment_url: string | null
  payment_expires_at: string | null
}

export interface ApiOrderSummary {
  order_number: string
  token: string
  created_at: string | null
  channel: 'takeaway' | 'delivery'
  status: OrderStatus
  payment_status: PaymentStatus
  delivery_status: string | null
  total: number
}

export interface ApiReorderPreview {
  branch: { id: number; name: string }
  original_branch: { id: number; name: string | null }
  items: {
    product_name: string
    variant_name: string | null
    modifier_names: string[]
    quantity: number
    previous_unit_price: number
    unavailable_reason: string | null
    current: (Omit<ApiOrderItem, 'note' | 'modifiers'> & {
      product_id: number
      variant_id: number | null
      image_url: string | null
      modifiers: { modifier_id: number; modifier_name: string; price_delta: number }[]
    }) | null
  }[]
}

export interface ApiPageMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

/* ---------- payload yang dikirim ke backend ---------- */

export interface OrderItemPayload {
  product_id: number
  variant_id?: number
  modifier_ids?: number[]
  quantity: number
  note?: string
}

export interface CreateOrderPayload {
  branch_id: number
  fulfillment: Fulfillment
  customer_name: string
  customer_phone: string
  note?: string
  delivery_address?: string
  delivery_area_id?: string
  courier_name?: string
  courier_service?: string
  items: OrderItemPayload[]
}

/* ---------- bentuk untuk UI ---------- */

export interface QuoteOption {
  courierName: string
  courierService: string
  fee: number
  etd: string | null
}

export interface OrderModifier {
  name: string
  priceDelta: number
}

export interface OrderItem {
  productName: string
  variantName: string | null
  quantity: number
  unitPrice: number
  lineTotal: number
  note: string | null
  modifiers: OrderModifier[]
}

export interface Order {
  orderNumber: string
  token: string
  channel: 'takeaway' | 'delivery'
  status: OrderStatus
  paymentStatus: PaymentStatus
  subtotal: number
  deliveryFee: number
  total: number
  customerName: string
  customerPhone: string
  note: string | null
  deliveryAddress: string | null
  courierName: string | null
  courierService: string | null
  deliveryStatus: string | null
  trackingUrl: string | null
  createdAt: string | null
  items: OrderItem[]
}

export interface PlacedOrder {
  payAtCounter?: boolean
  orderNumber: string
  token: string
  paymentUrl: string | null
  paymentExpiresAt: string | null
  order: Order
}

export interface OrderSummary {
  orderNumber: string
  token: string
  createdAt: string | null
  channel: 'takeaway' | 'delivery'
  status: OrderStatus
  paymentStatus: PaymentStatus
  deliveryStatus: string | null
  total: number
}

export interface PageMeta {
  currentPage: number
  lastPage: number
  perPage: number
  total: number
}
