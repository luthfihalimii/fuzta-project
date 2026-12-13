import { api } from '@/api/client'
import { useMock } from '@/config/env'
import { mapAddress, type Address, type AddressPayload, type ApiAddress } from '@/types/address'
import { sleep } from './mockUtils'

const MAX_ADDRESSES = 10

export const addressService = {
  /** `GET /me/addresses` — urut default dulu, lalu terlama. */
  async list(): Promise<Address[]> {
    if (useMock) {
      await sleep(200)
      return []
    }
    const res = await api.get<{ addresses: ApiAddress[] }>('/me/addresses')
    return (res.addresses ?? []).map(mapAddress)
  },

  /** `POST /me/addresses` — alamat pertama otomatis jadi default. */
  async create(payload: AddressPayload): Promise<Address> {
    if (useMock) {
      await sleep(400)
      return {
        id: 'mock-1',
        label: payload.label ?? '',
        recipientName: payload.recipient_name ?? '',
        phone: payload.phone ?? '',
        address: payload.address ?? '',
        areaId: payload.area_id ?? '',
        notes: payload.notes ?? null,
        isDefault: true,
      }
    }
    const res = await api.post<{ address: ApiAddress }>('/me/addresses', payload)
    return mapAddress(res.address)
  },

  /** `PATCH /me/addresses/{id}` — semantik PATCH, kirim field yang berubah saja. */
  async update(id: string, payload: AddressPayload): Promise<Address> {
    if (useMock) {
      await sleep(300)
      const current = (await this.list()).find((a) => a.id === id)
      if (!current) throw new Error('Alamat tidak ditemukan.')
      return { ...current, ...(payload.label ? { label: payload.label } : {}) }
    }
    const res = await api.patch<{ address: ApiAddress }>(`/me/addresses/${Number(id)}`, payload)
    return mapAddress(res.address)
  },

  /** `DELETE /me/addresses/{id}` → 204 tanpa body. */
  async remove(id: string): Promise<void> {
    if (useMock) {
      await sleep(200)
      return
    }
    await api.delete<void>(`/me/addresses/${Number(id)}`)
  },

  maxAddresses: MAX_ADDRESSES,
}
