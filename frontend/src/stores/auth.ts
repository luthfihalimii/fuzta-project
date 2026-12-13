import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { authService } from '@/services/authService'
import type { AuthSession, AuthUser } from '@/types/auth'

const STORAGE_KEY = 'pf_session'

/**
 * Sesi format lama menyimpan `{ token, user: { email } }`. Akun customer backend
 * memakai nomor HP, jadi sesi lama sengaja dianggap tidak valid (logout paksa)
 * daripada menampilkan data yang salah.
 */
function loadSession(): AuthSession | null {
  try {
    const parsed = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? 'null') as
      | { token?: unknown; user?: unknown; expiresAt?: unknown }
      | null
    if (!parsed || typeof parsed.token !== 'string') return null

    const user = parsed.user as Partial<AuthUser> | undefined
    if (!user || typeof user.phone !== 'string' || typeof user.name !== 'string') {
      localStorage.removeItem(STORAGE_KEY)
      return null
    }

    return {
      token: parsed.token,
      user: { id: String(user.id ?? ''), name: user.name, phone: user.phone },
      expiresAt: typeof parsed.expiresAt === 'string' ? parsed.expiresAt : null,
    }
  } catch {
    return null
  }
}

export const useAuthStore = defineStore('auth', () => {
  const saved = loadSession()
  const token = ref<string | null>(saved?.token ?? null)
  const user = ref<AuthUser | null>(saved?.user ?? null)
  const expiresAt = ref<string | null>(saved?.expiresAt ?? null)

  const isAuthenticated = computed(() => token.value !== null)
  const displayName = computed(() => user.value?.name ?? '')

  function persist(session: AuthSession): void {
    token.value = session.token
    user.value = session.user
    expiresAt.value = session.expiresAt
    localStorage.setItem(
      STORAGE_KEY,
      JSON.stringify({ token: session.token, user: session.user, expiresAt: session.expiresAt }),
    )
  }

  async function login(phone: string, password: string): Promise<void> {
    persist(await authService.login(phone, password))
  }

  async function register(name: string, phone: string, password: string): Promise<void> {
    persist(await authService.register({ name, phone, password }))
  }

  /** Ambil ulang profil dari server (mis. setelah halaman di-refresh). */
  async function refresh(): Promise<void> {
    const fresh = await authService.me()
    user.value = fresh
    if (token.value) {
      localStorage.setItem(
        STORAGE_KEY,
        JSON.stringify({ token: token.value, user: fresh, expiresAt: expiresAt.value }),
      )
    }
  }

  async function updateName(name: string): Promise<void> {
    const fresh = await authService.updateName(name)
    user.value = fresh
    if (token.value) {
      localStorage.setItem(
        STORAGE_KEY,
        JSON.stringify({ token: token.value, user: fresh, expiresAt: expiresAt.value }),
      )
    }
  }

  /**
   * Logout lokal + cabut token di server.
   * Tetap SINKRON karena dipanggil dari `onUnauthorized` di main.ts.
   */
  function logout(): void {
    const current = token.value
    token.value = null
    user.value = null
    expiresAt.value = null
    localStorage.removeItem(STORAGE_KEY)
    if (current) void authService.revoke(current).catch(() => {})
  }

  return { token, user, expiresAt, isAuthenticated, displayName, login, register, refresh, updateName, logout }
})
