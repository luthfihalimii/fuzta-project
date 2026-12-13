/**
 * Alamat tersimpan customer.
 *
 * Sumber: `docs/API_DOCUMENTATION.md` §5.13 / `StoreCustomerAddressRequest`,
 * `CustomerAddressPayload`. Maksimal 10 alamat, satu default.
 */

export interface ApiAddress {
  id: number
  label: string
  recipient_name: string
  phone: string
  address: string
  area_id: string
  notes: string | null
  is_default: boolean
}

export interface Address {
  id: string
  label: string
  recipientName: string
  phone: string
  address: string
  areaId: string
  notes: string | null
  isDefault: boolean
}

/** Payload POST/PATCH. Semua opsional agar PATCH bisa parsial. */
export interface AddressPayload {
  label?: string
  recipient_name?: string
  phone?: string
  address?: string
  area_id?: string
  notes?: string
  is_default?: boolean
}

export function mapAddress(raw: ApiAddress): Address {
  return {
    id: String(raw.id),
    label: raw.label,
    recipientName: raw.recipient_name,
    phone: raw.phone,
    address: raw.address,
    areaId: raw.area_id,
    notes: raw.notes,
    isDefault: raw.is_default,
  }
}
