const BASE_URL = (import.meta.env.VITE_API_URL ?? '').replace(/\/+$/, '')
const DEFAULT_TIMEOUT_MS = 15_000

export class ApiError extends Error {
  constructor(
    /** HTTP status. 0 = gagal terhubung / timeout (tidak ada respons). */
    public readonly status: number,
    message: string,
    public readonly data?: unknown,
    /** Error validasi per-field dari Laravel (422): { field: ["pesan", ...] }. */
    public readonly errors?: Record<string, string[]>,
  ) {
    super(message)
    this.name = 'ApiError'
  }
}

/**
 * Client tidak meng-import store atau router supaya tidak terjadi circular import.
 * Keduanya dihubungkan sekali di main.ts lewat configureClient().
 */
interface ClientHooks {
  getToken: () => string | null
  onUnauthorized: () => void
}

let hooks: ClientHooks = { getToken: () => null, onUnauthorized: () => {} }

export function configureClient(next: Partial<ClientHooks>): void {
  hooks = { ...hooks, ...next }
}

type QueryValue = string | number | boolean | null | undefined

export interface RequestOptions {
  query?: Record<string, QueryValue>
  headers?: Record<string, string>
  /** false untuk endpoint publik (login, daftar produk). Default: true */
  auth?: boolean
  signal?: AbortSignal
  timeoutMs?: number
}

function buildUrl(path: string, query?: Record<string, QueryValue>): string {
  const url = `${BASE_URL}${path.startsWith('/') ? path : `/${path}`}`
  if (!query) return url
  const params = new URLSearchParams()
  for (const [key, value] of Object.entries(query)) {
    if (value !== undefined && value !== null) params.set(key, String(value))
  }
  const qs = params.toString()
  return qs ? `${url}?${qs}` : url
}

async function parseBody(res: Response): Promise<unknown> {
  const text = await res.text()
  if (!text) return undefined
  try {
    return JSON.parse(text)
  } catch {
    return text
  }
}

function messageFrom(data: unknown, status: number): string {
  if (typeof data === 'object' && data !== null && 'message' in data) {
    const m = (data as { message: unknown }).message
    if (typeof m === 'string' && m) return m
  }
  if (status === 401) return 'Sesi berakhir atau kredensial salah.'
  if (status === 403) return 'Kamu tidak punya akses ke sumber ini.'
  if (status === 404) return 'Data tidak ditemukan.'
  if (status >= 500) return 'Server sedang bermasalah. Coba lagi nanti.'
  return `Permintaan gagal (${status}).`
}

/**
 * Laravel mengirim error validasi sebagai { message, errors: { field: [pesan] } }.
 * Bentuk lain (string, null, array) diabaikan supaya tidak menyesatkan pemanggil.
 */
function errorsFrom(data: unknown): Record<string, string[]> | undefined {
  if (typeof data !== 'object' || data === null) return undefined
  const raw = (data as { errors?: unknown }).errors
  if (typeof raw !== 'object' || raw === null || Array.isArray(raw)) return undefined

  const out: Record<string, string[]> = {}
  for (const [field, value] of Object.entries(raw as Record<string, unknown>)) {
    if (Array.isArray(value)) {
      const messages = value.filter((item): item is string => typeof item === 'string' && item !== '')
      if (messages.length > 0) out[field] = messages
    } else if (typeof value === 'string' && value !== '') {
      out[field] = [value]
    }
  }

  return Object.keys(out).length > 0 ? out : undefined
}

async function request<T>(method: string, path: string, body?: unknown, options: RequestOptions = {}): Promise<T> {
  const { query, headers, auth = true, signal, timeoutMs = DEFAULT_TIMEOUT_MS } = options

  const controller = new AbortController()
  const timer = setTimeout(() => controller.abort(), timeoutMs)
  signal?.addEventListener('abort', () => controller.abort(), { once: true })

  const finalHeaders: Record<string, string> = { Accept: 'application/json', ...headers }
  if (body !== undefined) finalHeaders['Content-Type'] = 'application/json'

  const token = auth ? hooks.getToken() : null
  if (token) finalHeaders.Authorization = `Bearer ${token}`

  let res: Response
  try {
    res = await fetch(buildUrl(path, query), {
      method,
      headers: finalHeaders,
      body: body !== undefined ? JSON.stringify(body) : undefined,
      signal: controller.signal,
    })
  } catch (e) {
    const aborted = e instanceof DOMException && e.name === 'AbortError'
    throw new ApiError(0, aborted ? 'Permintaan terlalu lama. Coba lagi.' : 'Tidak bisa terhubung ke server.')
  } finally {
    clearTimeout(timer)
  }

  const data = await parseBody(res)

  if (!res.ok) {
    // 401 pada endpoint publik (mis. login salah password) bukan "sesi berakhir"
    if (res.status === 401 && auth) hooks.onUnauthorized()
    throw new ApiError(res.status, messageFrom(data, res.status), data, errorsFrom(data))
  }

  return data as T
}

export const api = {
  get: <T>(path: string, options?: RequestOptions) => request<T>('GET', path, undefined, options),
  post: <T>(path: string, body?: unknown, options?: RequestOptions) => request<T>('POST', path, body, options),
  put: <T>(path: string, body?: unknown, options?: RequestOptions) => request<T>('PUT', path, body, options),
  patch: <T>(path: string, body?: unknown, options?: RequestOptions) => request<T>('PATCH', path, body, options),
  delete: <T>(path: string, options?: RequestOptions) => request<T>('DELETE', path, undefined, options),
}
