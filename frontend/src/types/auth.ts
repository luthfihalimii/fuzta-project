/**
 * Bentuk akun customer.
 *
 * Backend memakai NOMOR HP (bukan email): tabel `customers` hanya punya
 * `name`, `phone`, `password`, `is_active`, `last_login_at`.
 * Lihat docs/API_DOCUMENTATION.md §D.2–D.4.
 */

/** Apa adanya dari backend (`CustomerPayload`). */
export interface ApiCustomer {
  id: number
  name: string
  phone: string
  created_at?: string | null
  /** Hanya ada pada respons `GET /me`. */
  addresses_count?: number
}

export interface ApiAuthResponse {
  customer: ApiCustomer
  token: string
  /** ISO-8601, token berlaku 30 hari. */
  expires_at: string
}

/** Bentuk yang dipakai UI. `id` selalu string. */
export interface AuthUser {
  id: string
  name: string
  phone: string
}

export interface AuthSession {
  token: string
  user: AuthUser
  expiresAt: string | null
}

export interface RegisterPayload {
  name: string
  phone: string
  password: string
}
