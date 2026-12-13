<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import type { Product, ProductModifier, ProductVariant } from '@/types/product'
import { formatRupiah } from '@/utils/format'

const props = defineProps<{ product: Product | null }>()
const emit = defineEmits<{
  close: []
  confirm: [payload: { variant: ProductVariant | null; modifiers: ProductModifier[]; quantity: number }]
}>()

const open = computed(() => props.product !== null)

const selectedVariantId = ref<string | null>(null)
const selectedModifierIds = ref<string[]>([])
const quantity = ref(1)

/* ---------- fokus & scroll saat modal terbuka ---------- */
const dialogRef = ref<HTMLElement | null>(null)
let previouslyFocused: HTMLElement | null = null

watch(open, async (isOpen) => {
  if (isOpen) {
    previouslyFocused = document.activeElement as HTMLElement | null
    document.body.style.overflow = 'hidden'
    await nextTick()
    dialogRef.value?.focus()
    return
  }

  document.body.style.overflow = ''
  previouslyFocused?.focus()
  previouslyFocused = null
})

/** Jaga fokus tetap di dalam dialog saat Tab/Shift+Tab. */
function trapFocus(event: KeyboardEvent): void {
  if (event.key !== 'Tab' || !dialogRef.value) return

  const focusable = dialogRef.value.querySelectorAll<HTMLElement>(
    'button:not([disabled]), [href], input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])',
  )
  if (focusable.length === 0) return

  const first = focusable[0]
  const last = focusable[focusable.length - 1]

  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}

const variants = computed<ProductVariant[]>(() => props.product?.variants ?? [])
const groups = computed(() => props.product?.modifierGroups ?? [])
const hasVariants = computed(() => variants.value.length > 0)
const hasModifiers = computed(() => groups.value.length > 0)

const selectedVariant = computed<ProductVariant | null>(
  () => variants.value.find((v) => v.id === selectedVariantId.value) ?? null,
)

const allModifiers = computed<ProductModifier[]>(() => groups.value.flatMap((g) => g.modifiers))

const selectedModifiers = computed<ProductModifier[]>(() =>
  allModifiers.value.filter((m) => selectedModifierIds.value.includes(m.id)),
)

/** Harga satuan = varian (atau base) + total price_delta topping. */
const unitPrice = computed(() => {
  const base = selectedVariant.value?.price ?? props.product?.price ?? 0
  return base + selectedModifiers.value.reduce((sum, m) => sum + m.priceDelta, 0)
})

const lineTotal = computed(() => unitPrice.value * quantity.value)

// Reset pilihan setiap kali produk yang dibuka berganti.
watch(
  () => props.product?.id,
  () => {
    selectedVariantId.value = variants.value[0]?.id ?? null
    selectedModifierIds.value = []
    quantity.value = 1
  },
  { immediate: true },
)

function toggleModifier(modifier: ProductModifier): void {
  const index = selectedModifierIds.value.indexOf(modifier.id)
  if (index >= 0) selectedModifierIds.value.splice(index, 1)
  else selectedModifierIds.value.push(modifier.id)
}

function confirm(): void {
  emit('confirm', {
    variant: selectedVariant.value,
    modifiers: selectedModifiers.value,
    quantity: quantity.value,
  })
}
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-50 grid place-items-end bg-black/50 p-0 backdrop-blur-sm sm:place-items-center sm:p-4"
      role="dialog"
      aria-modal="true"
      :aria-label="`Atur pesanan ${product?.name}`"
      @click.self="emit('close')"
      @keydown.esc="emit('close')"
      @keydown="trapFocus"
    >
      <div
        ref="dialogRef"
        tabindex="-1"
        class="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-card bg-white shadow-lift outline-none sm:rounded-card"
      >
        <!-- Header -->
        <div class="sticky top-0 z-10 flex items-start gap-3 border-b border-neutral-100 bg-white/95 p-4 backdrop-blur">
          <div class="grid h-14 w-14 shrink-0 place-items-center overflow-hidden rounded-full bg-amber-100 text-2xl">
            <img v-if="product?.imageUrl" :src="product.imageUrl" :alt="product.name" class="h-full w-full object-cover" />
            <span v-else aria-hidden="true">🍕</span>
          </div>
          <div class="min-w-0 flex-1">
            <h2 class="truncate text-base font-extrabold text-emerald-950">{{ product?.name }}</h2>
            <p class="text-xs text-neutral-500">{{ formatRupiah(unitPrice) }} / item</p>
          </div>
          <button
            type="button"
            class="grid h-9 w-9 shrink-0 place-items-center rounded-full text-neutral-500 transition hover:bg-neutral-100"
            aria-label="Tutup"
            @click="emit('close')"
          >
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
              <path d="M6 6l12 12M18 6L6 18" />
            </svg>
          </button>
        </div>

        <div class="grid gap-5 p-4">
          <!-- Varian -->
          <fieldset v-if="hasVariants">
            <legend class="text-sm font-bold text-neutral-900">Pilih ukuran</legend>
            <p class="mb-2 text-xs text-neutral-500">Wajib dipilih satu.</p>
            <div class="grid gap-2">
              <label
                v-for="variant in variants"
                :key="variant.id"
                class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border p-3 transition"
                :class="variant.id === selectedVariantId ? 'border-emerald-600 bg-emerald-50' : 'border-neutral-200 hover:bg-neutral-50'"
              >
                <span class="flex items-center gap-2.5">
                  <input v-model="selectedVariantId" type="radio" :value="variant.id" class="h-4 w-4 accent-emerald-700" />
                  <span class="text-sm font-semibold">{{ variant.name }}</span>
                </span>
                <span class="text-sm font-bold text-neutral-800">{{ formatRupiah(variant.price) }}</span>
              </label>
            </div>
          </fieldset>

          <!-- Topping -->
          <fieldset v-for="group in groups" :key="group.id">
            <legend class="text-sm font-bold text-neutral-900">Tambah {{ group.name }}</legend>
            <p class="mb-2 text-xs text-neutral-500">Opsional, boleh lebih dari satu.</p>
            <div class="grid gap-2">
              <label
                v-for="modifier in group.modifiers"
                :key="modifier.id"
                class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border p-3 transition"
                :class="selectedModifierIds.includes(modifier.id) ? 'border-emerald-600 bg-emerald-50' : 'border-neutral-200 hover:bg-neutral-50'"
              >
                <span class="flex items-center gap-2.5">
                  <input
                    type="checkbox"
                    class="h-4 w-4 accent-emerald-700"
                    :checked="selectedModifierIds.includes(modifier.id)"
                    @change="toggleModifier(modifier)"
                  />
                  <span class="text-sm font-medium">{{ modifier.name }}</span>
                </span>
                <span class="text-xs font-bold text-orange-600">+{{ formatRupiah(modifier.priceDelta) }}</span>
              </label>
            </div>
          </fieldset>

          <p v-if="!hasVariants && !hasModifiers" class="text-sm text-neutral-600">
            Produk ini tidak punya pilihan tambahan.
          </p>

          <!-- Jumlah -->
          <div class="flex items-center justify-between rounded-xl bg-neutral-50 p-3">
            <span class="text-sm font-bold text-neutral-900">Jumlah</span>
            <div class="flex items-center gap-2">
              <button
                type="button"
                class="grid h-9 w-9 place-items-center rounded-full bg-white text-lg font-bold text-neutral-700 ring-1 ring-neutral-200 transition hover:bg-neutral-100 disabled:opacity-40"
                :disabled="quantity <= 1"
                aria-label="Kurangi jumlah"
                @click="quantity = Math.max(1, quantity - 1)"
              >
                −
              </button>
              <span class="w-7 text-center text-sm font-bold tabular-nums" aria-live="polite">{{ quantity }}</span>
              <button
                type="button"
                class="grid h-9 w-9 place-items-center rounded-full bg-white text-lg font-bold text-neutral-700 ring-1 ring-neutral-200 transition hover:bg-neutral-100 disabled:opacity-40"
                :disabled="quantity >= 99"
                aria-label="Tambah jumlah"
                @click="quantity = Math.min(99, quantity + 1)"
              >
                +
              </button>
            </div>
          </div>
        </div>

        <!-- Footer -->
        <div class="sticky bottom-0 border-t border-neutral-100 bg-white/95 p-4 backdrop-blur">
          <button type="button" class="btn-primary w-full" @click="confirm">
            Tambah ke keranjang · {{ formatRupiah(lineTotal) }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
