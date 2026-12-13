/**
 * Bentuk data produk.
 *
 * `Api*`  = apa adanya dari backend (`GET /api/v1/products?branch_id=`), snake_case.
 * tanpa prefix = bentuk yang dipakai UI, camelCase, id selalu string.
 *
 * Sumber bentuk Api: backend `CatalogProductPayload` (lihat docs/API_DOCUMENTATION.md).
 */

export interface ApiProductVariant {
  id: number
  name: string
  price: number
}

export interface ApiProductModifier {
  id: number
  name: string
  price_delta: number
}

export interface ApiProductModifierGroup {
  id: number
  name: string
  modifiers: ApiProductModifier[]
}

export interface ApiProduct {
  id: number
  name: string
  /** Bisa null dari backend. */
  description: string | null
  /** Bisa null bila produk tidak punya kategori. */
  category: { id: number; name: string } | null
  /** Harga dasar (integer rupiah). Untuk produk bervarian, harga final = harga varian. */
  base_price: number
  /** Bisa null bila belum diisi. Dipakai untuk hitung ongkir. */
  weight_grams: number | null
  /** URL absolut, atau null bila produk belum punya foto. */
  image_url: string | null
  variants: ApiProductVariant[]
  modifier_groups: ApiProductModifierGroup[]
}

export interface ProductVariant {
  id: string
  name: string
  price: number
}

export interface ProductModifier {
  id: string
  name: string
  priceDelta: number
}

export interface ProductModifierGroup {
  id: string
  name: string
  modifiers: ProductModifier[]
}

/**
 * Bentuk yang dipakai komponen UI.
 *
 * Field `category`/`weightGrams`/`variants`/`modifierGroups` sengaja opsional:
 * `src/data/mockProducts.ts` belum mengisinya dan UI belum memakainya.
 */
export interface Product {
  id: string
  name: string
  description: string
  /** Rupiah, bilangan bulat. Diambil dari `base_price`. */
  price: number
  imageUrl: string | null
  category?: { id: string; name: string } | null
  weightGrams?: number | null
  variants?: ProductVariant[]
  modifierGroups?: ProductModifierGroup[]
}
