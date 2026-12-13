import { api, ApiError } from '@/api/client'
import { useMock } from '@/config/env'
import { mapArea, type ApiArea, type Area } from '@/types/delivery'
import { sleep } from './mockUtils'

export const deliveryService = {
  /** `GET /delivery/areas?query=` — minimal 2 karakter. */
  async searchAreas(query: string): Promise<Area[]> {
    const trimmed = query.trim()
    if (trimmed.length < 2) return []

    if (useMock) {
      await sleep(400)
      return [
        { id: 'IDJP10', name: 'Kemang', city: 'Jakarta Selatan', province: 'DKI Jakarta', postalCode: '12730' },
      ]
    }

    try {
      const res = await api.get<{ areas: ApiArea[] }>('/delivery/areas', {
        auth: false,
        query: { query: trimmed },
      })

      return (res.areas ?? [])
        .map(mapArea)
        .filter((area): area is Area => area !== null)
    } catch (e) {
      // 502 = Biteship down; permudah pesan untuk user.
      if (e instanceof ApiError && e.status === 502) {
        throw new ApiError(502, 'Layanan pengiriman sedang tidak tersedia. Coba lagi nanti.')
      }
      throw e
    }
  },
}
