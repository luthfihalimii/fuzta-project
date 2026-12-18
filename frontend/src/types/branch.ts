/**
 * Bentuk data cabang.
 *
 * Sumber bentuk Api: backend `BranchApiController` (lihat docs/API_DOCUMENTATION.md).
 */

export interface ApiBranch {
  id: number
  code: string
  name: string
  address: string | null
  phone: string | null
  /** Format "HH:MM", zona Asia/Jakarta. */
  opens_at: string
  closes_at: string
  /** Dihitung server pada saat request. */
  is_open: boolean
  is_closed_all_day?: boolean
  /** true bila cabang sudah punya `delivery_area_id` (bisa melayani delivery). */
  supports_delivery: boolean
}

export interface Branch {
  id: string
  code: string
  name: string
  address: string | null
  phone: string | null
  opensAt: string
  closesAt: string
  isOpen: boolean
  isClosedAllDay?: boolean
  supportsDelivery: boolean
}

export function mapBranch(raw: ApiBranch): Branch {
  return {
    id: String(raw.id),
    code: raw.code,
    name: raw.name,
    address: raw.address,
    phone: raw.phone,
    opensAt: raw.opens_at,
    closesAt: raw.closes_at,
    isOpen: raw.is_open,
    isClosedAllDay: raw.is_closed_all_day ?? false,
    supportsDelivery: raw.supports_delivery,
  }
}
