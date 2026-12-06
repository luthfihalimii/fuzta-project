/**
 * Data kontak pembeli (nama + nomor HP) yang diingat di perangkat ini, supaya
 * pembeli tamu tidak mengetik ulang di pesanan berikutnya. Tidak pernah dikirim
 * ke mana pun selain saat membuat pesanan.
 */
const KEY = 'pf_contact'

export interface SavedContact {
  name: string
  phone: string
}

export function loadContact(): SavedContact | null {
  try {
    const raw = JSON.parse(localStorage.getItem(KEY) ?? 'null') as Partial<SavedContact> | null
    if (raw && typeof raw.name === 'string' && typeof raw.phone === 'string') {
      return { name: raw.name, phone: raw.phone }
    }
  } catch {
    // data rusak atau storage diblokir: anggap tidak ada
  }
  return null
}

export function saveContact(contact: SavedContact): void {
  try {
    localStorage.setItem(KEY, JSON.stringify(contact))
  } catch {
    // storage penuh/diblokir: tidak fatal
  }
}
