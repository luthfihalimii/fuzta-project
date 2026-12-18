import { api } from '@/api/client'
import { useMock } from '@/config/env'
import type { ApiAuthResponse, ApiCustomer, AuthSession, AuthUser, RegisterPayload } from '@/types/auth'
import { normalizePhone } from '@/utils/phone'
import { sleep } from './mockUtils'

const STORAGE_KEY = 'pf_session'

export function mapCustomer(raw: ApiCustomer): AuthUser {
  return {
    id: String(raw.id),
    name: raw.name,
    phone: raw.phone,
  }
}

function mapSession(raw: ApiAuthResponse): AuthSession {
  return {
    token: raw.token,
    user: mapCustomer(raw.customer),
    expiresAt: raw.expires_at ?? null,
  }
}

function mockSession(name: string, phone: string): AuthSession {
  return {
    token: 'mock-jwt-token',
    user: { id: 'u1', name: name || 'Pelanggan', phone: normalizePhone(phone) },
    expiresAt: null,
  }
}

export const authService = {
  /** `POST /auth/login` — body `{ phone, password }`, bukan email. */
  async login(phone: string, password: string): Promise<AuthSession> {
    if (useMock) {
      await sleep(500)
      if (password.length < 6) throw new Error('Nomor HP atau password salah.')
      return mockSession(`Pelanggan ${normalizePhone(phone).slice(-4)}`, phone)
    }

    // auth:false — 422 "nomor/password salah" bukan sesi berakhir.
    const res = await api.post<ApiAuthResponse>(
      '/auth/login',
      { phone: normalizePhone(phone), password },
      { auth: false },
    )
    return mapSession(res)
  },

  /** `POST /auth/register` — langsung menerbitkan token. */
  async register(payload: RegisterPayload): Promise<AuthSession> {
    if (useMock) {
      await sleep(500)
      if (payload.password.length < 8) throw new Error('Password minimal 8 karakter.')
      return mockSession(payload.name, payload.phone)
    }

    const res = await api.post<ApiAuthResponse>(
      '/auth/register',
      { name: payload.name.trim(), phone: normalizePhone(payload.phone), password: payload.password },
      { auth: false },
    )
    return mapSession(res)
  },

  /** `GET /me` — profil terbaru (id, nama, nomor HP). */
  async me(): Promise<AuthUser> {
    if (useMock) {
      await sleep(200)
      const session = readStoredSession()
      if (!session) throw new Error('Sesi tidak ditemukan.')
      return session.user
    }

    const res = await api.get<{ customer: ApiCustomer }>('/me')
    return mapCustomer(res.customer)
  },

  /** `PATCH /me` — hanya nama yang bisa diubah. */
  async updateName(name: string): Promise<AuthUser> {
    if (useMock) {
      await sleep(200)
      const session = readStoredSession()
      if (!session) throw new Error('Sesi tidak ditemukan.')
      return { ...session.user, name }
    }

    const res = await api.patch<{ customer: ApiCustomer }>('/me', { name: name.trim() })
    return mapCustomer(res.customer)
  },

  /**
   * `POST /auth/logout` — mencabut token yang dipakai.
   * Token dikirim eksplisit karena store sudah menghapusnya lebih dulu.
   */
  async revoke(token: string): Promise<void> {
    if (useMock) return
    await api.post<void>('/auth/logout', undefined, {
      headers: { Authorization: `Bearer ${token}` },
    })
  },

  /** `POST /auth/forgot-password` — kirim kode reset ke email terdaftar. */
  async requestPasswordReset(email: string): Promise<{ message: string }> {
    if (useMock) {
      await sleep(300)
      return { message: 'Jika email terdaftar, kode reset sudah dikirim.' }
    }
    return api.post<{ message: string }>(
      '/auth/forgot-password',
      { email: email.trim().toLowerCase() },
      { auth: false },
    )
  },

  /** `POST /auth/reset-password` — tukar kode 6 digit dengan kata sandi baru. */
  async resetPassword(
    email: string,
    code: string,
    password: string,
    passwordConfirmation: string,
  ): Promise<void> {
    if (useMock) {
      await sleep(300)
      return
    }
    await api.post<void>(
      '/auth/reset-password',
      {
        email: email.trim().toLowerCase(),
        code,
        password,
        password_confirmation: passwordConfirmation,
      },
      { auth: false },
    )
  },
}

/** Dipakai mock agar tetap membaca sesi yang tersimpan. */
function readStoredSession(): AuthSession | null {
  try {
    const raw = localStorage.getItem(STORAGE_KEY)
    return raw ? (JSON.parse(raw) as AuthSession) : null
  } catch {
    return null
  }
}
