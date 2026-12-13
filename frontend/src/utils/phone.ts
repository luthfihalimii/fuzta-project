/**
 * Aturan nomor HP HARUS sama dengan backend.
 *
 * Backend menormalkan `+62`/`62` → `0` sebelum validasi, lalu memakai
 * regex `/^08\d{8,12}$/` untuk register/login/alamat
 * (`app/Http/Requests/RegisterCustomerRequest.php`, `PhoneNumber.php`).
 *
 * Perhatian: `POST /orders` TIDAK menormalkan, regex-nya `^08[0-9]{8,13}$`.
 * Jadi kirim selalu hasil `normalizePhone()` agar aman di kedua jalur.
 */

export function normalizePhone(input: string): string {
  const cleaned = input.replace(/[\s\-().]/g, '')

  if (cleaned.startsWith('+62')) return `0${cleaned.slice(3)}`
  if (cleaned.startsWith('62')) return `0${cleaned.slice(2)}`

  return cleaned
}

/** Setara regex backend untuk akun: `^08\d{8,12}$`. */
export function isValidPhone(input: string): boolean {
  return /^08\d{8,12}$/.test(normalizePhone(input))
}

/** Untuk ditampilkan: 0812-3456-7890. */
export function formatPhone(input: string): string {
  const digits = normalizePhone(input)
  if (digits.length < 8) return input
  return digits.replace(/^(\d{4})(\d{4})(\d+)$/, '$1-$2-$3')
}
