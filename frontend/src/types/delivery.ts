/**
 * Cabang & area pengiriman.
 *
 * Sumber bentuk Api: `BranchApiController` dan `DeliveryAreaController`
 * (lihat docs/API_DOCUMENTATION.md §D).
 */

export interface ApiArea {
  id: string | null
  name: string | null
  city: string | null
  province: string | null
  postal_code: string | null
}

export interface Area {
  id: string
  name: string
  city: string | null
  province: string | null
  postalCode: string | null
}

export function mapArea(raw: ApiArea): Area | null {
  // Backend bisa mengirim field null (diteruskan apa adanya dari Biteship).
  if (!raw.id || !raw.name) return null
  return {
    id: raw.id,
    name: raw.name,
    city: raw.city,
    province: raw.province,
    postalCode: raw.postal_code,
  }
}
