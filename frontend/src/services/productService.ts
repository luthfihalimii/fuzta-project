import { api, ApiError } from '@/api/client'
import { useMock } from '@/config/env'
import { mockProducts } from '@/data/mockProducts'
import { mapBranch, type ApiBranch, type Branch } from '@/types/branch'
import type { ApiProduct, Product } from '@/types/product'
import { sleep } from './mockUtils'

/** Backend mengirim snake_case + id number; UI memakai camelCase + id string. */
export function mapProduct(raw: ApiProduct): Product {
  return {
    id: String(raw.id),
    name: raw.name,
    description: raw.description ?? '',
    price: raw.base_price,
    imageUrl: raw.image_url ?? null,
    category: raw.category ? { id: String(raw.category.id), name: raw.category.name } : null,
    weightGrams: raw.weight_grams ?? null,
    variants: (raw.variants ?? []).map((variant) => ({
      id: String(variant.id),
      name: variant.name,
      price: variant.price,
    })),
    modifierGroups: (raw.modifier_groups ?? []).map((group) => ({
      id: String(group.id),
      name: group.name,
      modifiers: (group.modifiers ?? []).map((modifier) => ({
        id: String(modifier.id),
        name: modifier.name,
        priceDelta: modifier.price_delta,
      })),
    })),
  }
}

/**
 * `GET /products` mewajibkan `branch_id`. Selama layar pemilih cabang belum ada
 * (Tahap C), cabang pertama yang sedang buka dipakai sebagai default dan di-cache
 * per sesi. Cache sengaja tidak disimpan ke localStorage agar tidak basi.
 */
let cachedBranchId: number | null = null

/* ---------- cache katalog singkat ---------- */
const CACHE_TTL_MS = 60_000

interface CatalogCache {
  products: Product[]
  at: number
}
const catalogCache = new Map<number, CatalogCache>()
/** Permintaan yang sedang berjalan, agar Menu + BestSeller tidak dobel. */
const inflight = new Map<number, Promise<Product[]>>()

function invalidateCatalog(): void {
  catalogCache.clear()
  inflight.clear()
}

async function resolveBranchId(): Promise<number> {
  if (cachedBranchId !== null) return cachedBranchId

  const res = await api.get<{ branches: ApiBranch[] }>('/branches', { auth: false })
  const branches = res.branches ?? []
  if (branches.length === 0) {
    throw new ApiError(0, 'Belum ada cabang aktif. Hubungi admin.')
  }

  const preferred = branches.find((branch) => branch.is_open) ?? branches[0]
  cachedBranchId = preferred.id
  return cachedBranchId
}

async function fetchProducts(id: number): Promise<Product[]> {
  const cached = catalogCache.get(id)
  if (cached && Date.now() - cached.at < CACHE_TTL_MS) return cached.products

  const running = inflight.get(id)
  if (running) return running

  const request = api
    .get<{ products: ApiProduct[] }>('/products', { auth: false, query: { branch_id: id } })
    .then((res) => {
      const products = (res.products ?? []).map(mapProduct)
      catalogCache.set(id, { products, at: Date.now() })
      return products
    })
    .finally(() => inflight.delete(id))

  inflight.set(id, request)
  return request
}

export const productService = {
  async getProducts(branchId?: string | number): Promise<Product[]> {
    if (useMock) {
      await sleep(400)
      return structuredClone(mockProducts)
    }

    const id = branchId === undefined ? await resolveBranchId() : Number(branchId)
    return fetchProducts(id)
  },

  /** Untuk layar pemilih cabang. Sudah dipetakan ke camelCase. */
  async getBranches(): Promise<Branch[]> {
    if (useMock) {
      await sleep(200)
      return []
    }
    const res = await api.get<{ branches: ApiBranch[] }>('/branches', { auth: false })
    return (res.branches ?? []).map(mapBranch)
  },

  /** Dipakai setelah user memilih cabang agar pilihan itu yang dipakai berikutnya. */
  setDefaultBranch(branchId: string | number): void {
    cachedBranchId = Number(branchId)
  },

  /** Paksa ambil ulang, mis. setelah tombol "Coba lagi". */
  invalidate: invalidateCatalog,
}
