<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import type { Product, ProductModifier, ProductVariant } from '@/types/product'
import ProductOptionsModal from '@/components/product/ProductOptionsModal.vue'
import { useCartStore } from '@/stores/cart'
import { formatRupiah } from '@/utils/format'

const props = defineProps<{ product: Product }>()

const cart = useCartStore()
const added = ref(false)
const imageFailed = ref(false)
const modalOpen = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined

const showImage = computed(() => props.product.imageUrl !== null && !imageFailed.value)

const variants = computed<ProductVariant[]>(() => props.product.variants ?? [])
const hasVariants = computed(() => variants.value.length > 0)
const hasModifiers = computed(() => (props.product.modifierGroups ?? []).length > 0)
const needsOptions = computed(() => hasVariants.value || hasModifiers.value)

const inCart = computed(() => cart.quantityOf(props.product.id))

/** Harga terendah agar tidak menyesatkan saat varian punya harga berbeda. */
const fromPrice = computed(() => {
  if (!hasVariants.value) return props.product.price
  return Math.min(...variants.value.map((v) => v.price))
})

function flashAdded(): void {
  added.value = true
  clearTimeout(timer)
  timer = setTimeout(() => (added.value = false), 1200)
}

/**
 * Baris keranjang untuk produk tanpa pilihan (tanpa varian & topping).
 * Dipakai untuk stepper langsung di kartu, jadi tidak perlu ke mana-mana
 * hanya untuk mengubah jumlah.
 */
const plainLine = computed(() =>
  needsOptions.value
    ? null
    : (cart.items.find(
        (item) => item.productId === props.product.id && item.variantId === null && item.modifiers.length === 0,
      ) ?? null),
)

function handleAdd(): void {
  if (needsOptions.value) {
    modalOpen.value = true
    return
  }

  cart.addToCart(props.product)
  flashAdded()
}

function changeQuantity(delta: number): void {
  const line = plainLine.value
  if (line) cart.updateQuantity(line.key, line.quantity + delta)
}

function handleConfirm(payload: {
  variant: ProductVariant | null
  modifiers: ProductModifier[]
  quantity: number
}): void {
  cart.addToCart(props.product, payload.variant ?? undefined, payload.modifiers, payload.quantity)
  modalOpen.value = false
  flashAdded()
}

onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <article class="group relative flex flex-col overflow-hidden rounded-card bg-white shadow-soft ring-1 ring-black/[0.06] transition duration-300 ease-out hover:-translate-y-1.5 hover:shadow-lift">
    <!-- Foto penuh di bagian atas, seperti kartu produk pada referensi -->
    <div class="relative h-44 overflow-hidden bg-gradient-to-br from-amber-100 via-crust to-amber-50">
      <img
        v-if="showImage"
        :src="product.imageUrl!"
        :alt="product.name"
        loading="lazy"
        class="h-full w-full object-cover transition duration-500 group-hover:scale-105"
        @error="imageFailed = true"
      />
      <div v-else class="grid h-full w-full place-items-center" aria-hidden="true">
        <div class="absolute inset-0 bg-grain opacity-70" />
        <span class="relative text-7xl drop-shadow-xl transition duration-500 group-hover:scale-110">🍕</span>
      </div>

      <!-- Jumlah di keranjang -->
      <span
        v-if="inCart > 0"
        class="absolute right-3 top-3 grid h-7 min-w-7 place-items-center rounded-full bg-tomato px-1.5 text-xs font-extrabold text-white shadow-soft ring-2 ring-white animate-pop-in"
        :aria-label="`${inCart} di keranjang`"
      >
        {{ inCart }}
      </span>

      <span
        v-if="product.category"
        class="absolute left-3 top-3 rounded-lg bg-tomato px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-white shadow-soft"
      >
        {{ product.category.name }}
      </span>
    </div>

    <!-- Isi -->
    <div class="flex flex-1 flex-col p-4">
      <h3 class="font-display text-[15px] font-extrabold leading-snug text-emerald-950" style="font-stretch: 108%">{{ product.name }}</h3>
      <p class="mt-1 line-clamp-2 min-h-[2rem] text-xs leading-relaxed text-neutral-500">
        {{ product.description || 'Dibuat segar saat dipesan.' }}
      </p>

      <div v-if="needsOptions" class="mt-2 flex flex-wrap gap-1">
        <span v-if="hasVariants" class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-800">
          {{ variants.length }} ukuran
        </span>
        <span v-if="hasModifiers" class="rounded-full bg-orange-50 px-2 py-0.5 text-[10px] font-bold text-orange-700">
          bisa tambah topping
        </span>
      </div>

      <div class="mt-auto flex items-end justify-between gap-2 pt-4">
        <div class="min-w-0">
          <p v-if="hasVariants" class="text-[10px] font-semibold uppercase tracking-wide text-neutral-400">mulai</p>
          <p class="text-lg font-extrabold leading-tight text-tomato">{{ formatRupiah(fromPrice) }}</p>
          <p v-if="inCart > 0" class="text-[11px] font-medium text-emerald-700">{{ inCart }} di keranjang</p>
        </div>

        <div
          v-if="plainLine"
          class="flex shrink-0 items-center gap-1 rounded-full bg-emerald-50 p-1 ring-1 ring-emerald-200"
          role="group"
          :aria-label="`Jumlah ${product.name}`"
        >
          <button
            type="button"
            class="grid h-8 w-8 place-items-center rounded-full bg-white text-lg font-bold leading-none text-emerald-800 shadow-sm transition hover:bg-emerald-100"
            :aria-label="`Kurangi ${product.name}`"
            @click="changeQuantity(-1)"
          >
            −
          </button>
          <span class="w-6 text-center text-sm font-extrabold tabular-nums text-emerald-950" aria-live="polite">{{ plainLine.quantity }}</span>
          <button
            type="button"
            class="grid h-8 w-8 place-items-center rounded-full bg-emerald-800 text-lg font-bold leading-none text-white shadow-sm transition hover:bg-emerald-900 disabled:opacity-40"
            :disabled="plainLine.quantity >= 99"
            :aria-label="`Tambah ${product.name}`"
            @click="changeQuantity(1)"
          >
            +
          </button>
        </div>

        <!-- Tombol bergaris seperti "Order Now" pada referensi; terisi hijau saat baru ditambahkan -->
        <button
          v-else
          type="button"
          class="inline-flex shrink-0 items-center gap-1.5 rounded-xl border px-4 py-2.5 text-xs font-bold transition duration-200 hover:-translate-y-0.5 active:translate-y-0 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700"
          :class="added
            ? 'border-emerald-600 bg-emerald-600 text-white'
            : 'border-emerald-800/40 bg-white text-emerald-900 hover:border-emerald-800 hover:bg-emerald-800 hover:text-white'"
          @click="handleAdd"
        >
          <svg v-if="!added" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true">
            <path d="M12 5v14M5 12h14" />
          </svg>
          {{ added ? 'Ditambahkan' : needsOptions ? 'Atur' : 'Tambah' }}
        </button>
      </div>
    </div>

    <ProductOptionsModal
      :product="modalOpen ? product : null"
      @close="modalOpen = false"
      @confirm="handleConfirm"
    />
  </article>
</template>
