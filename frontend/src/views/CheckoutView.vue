<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useRouter } from 'vue-router'
import { ApiError } from '@/api/client'
import EmptyState from '@/components/common/EmptyState.vue'
import OrderModeBar from '@/components/layout/OrderModeBar.vue'
import { useDeliveryQuote } from '@/composables/useDeliveryQuote'
import { addressService } from '@/services/addressService'
import { orderService } from '@/services/orderService'
import { useAuthStore } from '@/stores/auth'
import { useBranchStore } from '@/stores/branch'
import { useCartStore } from '@/stores/cart'
import { useOrderStore } from '@/stores/order'
import type { Address } from '@/types/address'
import type { CreateOrderPayload, OrderItemPayload } from '@/types/order'
import { loadContact, saveContact } from '@/utils/contact'
import { formatRupiah } from '@/utils/format'
import { securePaymentUrl } from '@/utils/paymentUrl'
import { isValidPhone, normalizePhone } from '@/utils/phone'
import { uuid } from '@/utils/uuid'

/**
 * Checkout SATU halaman: item → cara ambil → (alamat bila diantar) → nama & HP.
 * Tanpa login. Cabang & cara ambil sudah dipilih di bar atas (OrderModeBar).
 */
const router = useRouter()
const auth = useAuthStore()
const cart = useCartStore()
const orderStore = useOrderStore()
const branch = useBranchStore()
const { selectedId: branchId, fulfillment } = storeToRefs(branch)

type Field = 'recipientName' | 'phone' | 'address' | 'note'

const remembered = loadContact()
const form = reactive<Record<Field, string>>({
  recipientName: auth.user?.name ?? remembered?.name ?? '',
  phone: auth.user?.phone ?? remembered?.phone ?? '',
  address: '',
  note: '',
})
const touched = reactive<Record<Field, boolean>>({
  recipientName: false,
  phone: false,
  address: false,
  note: false,
})
const showNote = ref(false)
const showCouriers = ref(false)
const brokenImages = reactive(new Set<string>())

/* ---------- item payload ---------- */
const itemsPayload = computed<OrderItemPayload[]>(() =>
  cart.items.map((item) => ({
    product_id: Number(item.productId),
    variant_id: item.variantId ? Number(item.variantId) : undefined,
    modifier_ids: item.modifiers.length > 0 ? item.modifiers.map((m) => Number(m.id)) : undefined,
    quantity: item.quantity,
  })),
)

/* ---------- pengiriman (composable) ---------- */
const branchOpen = computed(() => branch.selected?.isOpen === true)
const quote = useDeliveryQuote({ branchId, branchOpen, fulfillment, items: itemsPayload })
const {
  areaQuery,
  areas,
  areasLoading,
  areasError,
  selectedArea,
  options,
  quoteLoading,
  quoteError,
  selectedOptionKey,
  selectedOption,
  deliveryFee,
  optionKey,
  onAreaInput,
  pickArea,
  setAreaById,
} = quote

/* ---------- alamat tersimpan (hanya untuk yang sudah login) ---------- */
const savedAddresses = ref<Address[]>([])
const selectedSavedId = ref<string>('')
let savedLoaded = false

function applySavedAddress(id: string): void {
  selectedSavedId.value = id
  const saved = savedAddresses.value.find((a) => a.id === id)
  if (!saved) return

  form.recipientName = saved.recipientName
  form.phone = saved.phone
  form.address = saved.address
  setAreaById(saved.areaId, saved.label)
}

async function loadSavedAddresses(): Promise<void> {
  if (savedLoaded || !auth.isAuthenticated || fulfillment.value !== 'delivery') return
  savedLoaded = true
  try {
    savedAddresses.value = await addressService.list()
    const fallback = savedAddresses.value.find((a) => a.isDefault)
    if (fallback && form.address === '') applySavedAddress(fallback.id)
  } catch {
    // Gagal memuat alamat tidak boleh menghalangi checkout.
  }
}

let branchAvailabilityTimer: number | undefined

function refreshBranchAvailability(): void {
  if (document.visibilityState === 'visible') {
    void branch.load(true, { preserveSelection: true })
  }
}

onBeforeUnmount(() => window.clearInterval(branchAvailabilityTimer))

onMounted(() => {
  refreshBranchAvailability()
  branchAvailabilityTimer = window.setInterval(refreshBranchAvailability, 30_000)
  void loadSavedAddresses()
})
watch(fulfillment, () => void loadSavedAddresses())

/* ---------- submit ---------- */
const submitting = ref(false)
const submitError = ref<string | null>(null)
const fieldErrors = ref<Record<string, string[]>>({})

const pending = computed(() => orderStore.pendingCheckout(auth.user?.id ?? null))
const needsSignIn = ref(false)

/* ---------- validasi (samakan dengan backend) ---------- */
const errors = computed<Record<Field, string>>(() => {
  const needsAddress = fulfillment.value === 'delivery'
  return {
    recipientName: form.recipientName.trim().length < 2 ? 'Nama minimal 2 karakter.' : '',
    // Backend: normalisasi +62/62 -> 08, lalu /^08[0-9]{8,13}$/.
    phone: isValidPhone(form.phone) ? '' : 'Masukkan nomor HP yang valid, contoh 081234567890.',
    address:
      needsAddress && form.address.trim().length < 10
        ? 'Alamat lengkap minimal 10 karakter (jalan, nomor, kecamatan).'
        : '',
    note: form.note.length > 500 ? 'Catatan maksimal 500 karakter.' : '',
  }
})

const isValid = computed(() => Object.values(errors.value).every((message) => message === ''))
const showError = (field: Field): string =>
  (touched[field] ? errors.value[field] : '') || fieldErrors.value[field]?.[0] || ''
const inputClass = (field: Field): string => `field${showError(field) ? ' field-invalid' : ''}`

const total = computed(() => cart.subtotal + deliveryFee.value)
const isDelivery = computed(() => fulfillment.value === 'delivery')
/** Cabang tutup: tombol dinonaktifkan karena backend pasti menolak. Info jam buka ada di bar cabang. */
const branchClosed = computed(() => branch.loaded && !branchOpen.value)

/** Validasi tingkat halaman sebelum memanggil API. */
function validateBeforeSubmit(): string | null {
  if (!branchId.value) return 'Pilih cabang terlebih dahulu.'
  if (!isDelivery.value) return null
  if (!branch.deliveryAvailable) return 'Cabang ini belum melayani pengiriman.'
  if (!selectedArea.value) return 'Pilih area pengiriman terlebih dahulu.'
  if (quoteError.value) return quoteError.value
  if (!selectedOption.value) return 'Ongkir belum tersedia. Tunggu sebentar atau pilih area lain.'
  return null
}

async function submit(): Promise<void> {
  if (submitting.value || needsSignIn.value) return
  ;(Object.keys(touched) as Field[]).forEach((field) => (touched[field] = true))
  submitError.value = null
  fieldErrors.value = {}

  if (pending.value?.token) {
    await router.push({ name: 'order-status', params: { token: pending.value.token }, query: { payment: 'unavailable' } })
    return
  }

  if (!pending.value && !isValid.value) {
    const firstInvalid = (Object.keys(errors.value) as Field[]).find((field) => errors.value[field])
    if (firstInvalid === 'note') showNote.value = true
    if (firstInvalid) document.getElementById(firstInvalid)?.focus()
    return
  }

  const blocked = pending.value ? null : validateBeforeSubmit()
  if (blocked) {
    submitError.value = blocked
    return
  }

  const payload = (): CreateOrderPayload => ({
    branch_id: Number(branchId.value),
    fulfillment: fulfillment.value,
    customer_name: form.recipientName.trim(),
    customer_phone: normalizePhone(form.phone),
    items: itemsPayload.value,
    ...(form.note.trim() ? { note: form.note.trim() } : {}),
    ...(isDelivery.value && selectedArea.value && selectedOption.value
      ? {
          delivery_address: form.address.trim(),
          delivery_area_id: selectedArea.value.id,
          courier_name: selectedOption.value.courierName,
          courier_service: selectedOption.value.courierService,
        }
      : {}),
  })

  submitting.value = true
  const attempt = pending.value ?? { key: uuid(), payload: payload(), customerId: auth.user?.id ?? null }
  orderStore.setPendingCheckout(attempt.customerId, attempt)

  const clearSubmittedCart = (): void => {
    if (JSON.stringify(payload()) === JSON.stringify(attempt.payload)) cart.clearCart()
  }

  try {
    const placed = await orderService.createOrder(attempt.payload, attempt.key)
    orderStore.setPendingCheckout(attempt.customerId, null)
    if (placed.paymentUrl) orderStore.setInvoiceCheckout(placed.token, attempt)
    saveContact({ name: attempt.payload.customer_name, phone: attempt.payload.customer_phone })
    orderStore.setLastOrder(placed)
    clearSubmittedCart()
    await router.replace({ name: 'order-status', params: { token: placed.token }, query: { new: '1' } })
    const paymentUrl = securePaymentUrl(placed.paymentUrl)
    const expiry = Date.parse(placed.paymentExpiresAt ?? '')
    if (paymentUrl && !(expiry <= Date.now()) &&
        placed.order.paymentStatus !== 'paid' && placed.order.status !== 'cancelled') {
      window.location.assign(paymentUrl)
    }
  } catch (e) {
    if (e instanceof ApiError) {
      fieldErrors.value = e.errors ?? {}

      // 502 saat /orders: order SUDAH tersimpan, hanya invoice DOKU yang gagal.
      if (e.status === 502) {
        const token = (e.data as { token?: unknown } | undefined)?.token
        if (typeof token === 'string' && token !== '') {
          orderStore.setPendingCheckout(attempt.customerId, { ...attempt, token })
          clearSubmittedCart()
          await router.replace({ name: 'order-status', params: { token }, query: { payment: 'unavailable' } })
          return
        }
      }

      if (e.status === 409 || e.status === 422) orderStore.setPendingCheckout(attempt.customerId, null)
      if (e.status === 401) needsSignIn.value = true
      submitError.value =
        e.status === 401 ? 'Sesi berakhir. Masuk kembali dengan akun yang sama untuk memulihkan pesanan.' :
          e.status === 0 ? 'Status pesanan belum diketahui. Pulihkan pesanan untuk melihat hasilnya.' : e.message
    } else {
      // Gagal jaringan (status 0): kunci DIPERTAHANKAN untuk retry.
      submitError.value = e instanceof Error ? e.message : 'Pesanan gagal dikirim. Coba lagi.'
    }
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <section class="container-page max-w-5xl py-6 pb-40 sm:py-10 lg:pb-10">
    <h1 class="page-title">Pesanan kamu</h1>

    <section v-if="pending || needsSignIn" class="mt-4 rounded-xl bg-amber-50 p-4 text-sm text-amber-900" aria-label="Pemulihan pesanan">
      <p role="status">
        {{ needsSignIn ? 'Sesi berakhir. Masuk kembali dengan akun yang sama.' : pending?.token ? 'Pesanan sudah tercatat. Pembayaran belum tersedia.' : 'Status pesanan belum diketahui. Pulihkan pesanan sebelum mengirim perubahan.' }}
      </p>
      <RouterLink
        v-if="needsSignIn"
        :to="{ name: 'login', query: { redirect: '/checkout' } }"
        class="btn-primary mt-3"
      >
        Masuk untuk memulihkan pesanan
      </RouterLink>
      <button v-else type="button" class="btn-primary mt-3 enabled:cursor-pointer" :disabled="submitting" @click="submit">
        {{ submitting ? 'Memulihkan…' : pending?.token ? 'Lihat pesanan' : 'Pulihkan pesanan' }}
      </button>
      <p v-if="submitError && cart.items.length === 0" class="mt-2" role="alert">{{ submitError }}</p>
    </section>

    <EmptyState
      v-if="cart.items.length === 0"
      class="mt-8"
      emoji="🛒"
      title="Belum ada pesanan"
      description="Pilih pizza dulu, lalu kembali ke sini untuk memesan."
    >
      <RouterLink :to="{ name: 'menu' }" class="btn-primary">Lihat menu</RouterLink>
    </EmptyState>

    <div v-else class="mt-6 grid items-start gap-5 lg:grid-cols-[1fr_20rem]">
      <form class="grid gap-4" novalidate @submit.prevent="submit">
        <!-- 1. Item (bisa diubah di sini, tidak ada halaman keranjang lagi) -->
        <section class="card p-4 sm:p-5" aria-label="Item pesanan">
          <ul class="divide-y divide-neutral-100">
            <li v-for="item in cart.items" :key="item.key" class="flex flex-wrap items-center gap-3 py-3 first:pt-0 last:pb-0">
              <div class="grid h-12 w-12 shrink-0 place-items-center overflow-hidden rounded-xl bg-gradient-to-br from-amber-100 to-crust text-xl ring-1 ring-black/5">
                <img
                  v-if="item.imageUrl && !brokenImages.has(item.key)"
                  :src="item.imageUrl"
                  :alt="item.name"
                  class="h-full w-full object-cover"
                  @error="brokenImages.add(item.key)"
                />
                <span v-else aria-hidden="true">🍕</span>
              </div>

              <div class="min-w-0 flex-1">
                <p class="break-words text-base font-extrabold text-emerald-950">{{ item.name }}</p>
                <p v-if="item.variantName || item.modifiers.length > 0" class="break-words text-sm text-neutral-700">
                  {{ [item.variantName, ...item.modifiers.map((m) => `+ ${m.name}`)].filter(Boolean).join(' · ') }}
                </p>
                <p class="text-base font-semibold text-neutral-700">{{ formatRupiah(item.price * item.quantity) }}</p>
              </div>

              <div class="ml-auto flex shrink-0 items-center gap-1 rounded-full bg-neutral-50 p-1 ring-1 ring-neutral-200/70">
                <button
                  type="button"
                  class="grid h-11 w-11 place-items-center rounded-full bg-white text-lg font-bold leading-none text-neutral-700 shadow-sm transition hover:bg-neutral-100"
                  :aria-label="item.quantity <= 1 ? `Hapus ${item.name}` : `Kurangi ${item.name}`"
                  @click="cart.updateQuantity(item.key, item.quantity - 1)"
                >
                  {{ item.quantity <= 1 ? '🗑' : '−' }}
                </button>
                <span class="w-6 text-center text-sm font-extrabold tabular-nums" aria-live="polite">{{ item.quantity }}</span>
                <button
                  type="button"
                  class="grid h-11 w-11 place-items-center rounded-full bg-white text-lg font-bold leading-none text-neutral-700 shadow-sm transition hover:bg-neutral-100 disabled:opacity-40"
                  :disabled="item.quantity >= 99"
                  :aria-label="`Tambah ${item.name}`"
                  @click="cart.updateQuantity(item.key, item.quantity + 1)"
                >
                  +
                </button>
              </div>
            </li>
          </ul>
          <RouterLink :to="{ name: 'menu' }" class="mt-3 inline-block py-3 text-base font-bold text-emerald-700 underline underline-offset-2">
            + Tambah menu lain
          </RouterLink>
        </section>

        <!-- 2. Ambil / diantar + cabang -->
        <section class="card p-4 sm:p-5" aria-label="Cara pengambilan">
          <h2 class="mb-3 text-lg font-bold text-emerald-950">Cara menerima pesanan</h2>
          <OrderModeBar compact />
        </section>

        <!-- 3. Alamat (hanya bila diantar) -->
        <fieldset v-if="isDelivery" class="card p-4 sm:p-5">
          <legend class="sr-only">Alamat pengiriman</legend>
          <h2 class="text-base font-bold text-emerald-950">Alamat pengiriman</h2>

          <div v-if="savedAddresses.length > 0" class="mt-3 grid gap-1.5">
            <label for="savedAddress" class="text-sm font-semibold">Pakai alamat tersimpan</label>
            <select
              id="savedAddress"
              :value="selectedSavedId"
              class="field"
              @change="applySavedAddress(($event.target as HTMLSelectElement).value)"
            >
              <option value="">— Ketik alamat baru —</option>
              <option v-for="saved in savedAddresses" :key="saved.id" :value="saved.id">
                {{ saved.label }} — {{ saved.recipientName }}{{ saved.isDefault ? ' (default)' : '' }}
              </option>
            </select>
          </div>

          <div class="mt-3 grid gap-1.5">
            <label for="area" class="text-sm font-semibold">Area / kecamatan</label>
            <input
              id="area"
              :value="areaQuery"
              type="search"
              placeholder="Ketik, contoh: Kemang"
              autocomplete="off"
              class="field"
              :aria-invalid="!!areasError"
              @input="onAreaInput(($event.target as HTMLInputElement).value)"
            />
            <p v-if="areasLoading" class="text-xs text-neutral-500">Mencari area…</p>
            <p v-else-if="areasError" class="text-xs text-red-600" role="alert">{{ areasError }}</p>
            <p v-else-if="selectedArea" class="text-xs font-medium text-emerald-700">
              ✓ {{ selectedArea.name }}{{ selectedArea.city ? `, ${selectedArea.city}` : '' }}
            </p>

            <ul v-if="areas.length > 0" class="mt-1 grid gap-1 rounded-xl bg-neutral-50 p-1">
              <li v-for="area in areas" :key="area.id">
                <button type="button" class="w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-white" @click="pickArea(area)">
                  <span class="font-semibold">{{ area.name }}</span>
                  <span class="block text-xs text-neutral-500">
                    {{ [area.city, area.province, area.postalCode].filter(Boolean).join(' · ') }}
                  </span>
                </button>
              </li>
            </ul>
          </div>

          <div class="mt-3 grid gap-1.5">
            <label for="address" class="text-sm font-semibold">Alamat lengkap</label>
            <textarea
              id="address"
              v-model="form.address"
              rows="2"
              autocomplete="street-address"
              placeholder="Jalan, nomor rumah, RT/RW, patokan"
              :class="inputClass('address')"
              :aria-invalid="!!showError('address')"
              aria-describedby="address-error"
              @blur="touched.address = true"
            />
            <p id="address-error" class="empty:hidden text-xs text-red-600" role="alert">{{ showError('address') }}</p>
          </div>

          <!-- Kurir: termurah dipilih otomatis -->
          <div class="mt-1">
            <p v-if="quoteLoading" class="text-xs text-neutral-500">Menghitung ongkir…</p>
            <p v-else-if="quoteError" class="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800" role="alert">
              {{ quoteError }}
            </p>
            <p v-else-if="!selectedArea" class="text-xs text-neutral-500">Pilih area dulu, ongkir muncul otomatis.</p>
            <template v-else-if="selectedOption">
              <div class="flex items-center justify-between gap-3 rounded-xl bg-emerald-50 px-3 py-2.5">
                <span class="min-w-0">
                  <span class="block truncate text-sm font-bold text-emerald-950">
                    {{ selectedOption.courierName }} · {{ selectedOption.courierService }}
                  </span>
                  <span class="block text-xs text-neutral-500">
                    {{ selectedOption.etd ? `Estimasi ${selectedOption.etd}` : 'Kurir termurah dipilih otomatis' }}
                  </span>
                </span>
                <span class="shrink-0 text-sm font-extrabold text-emerald-950">{{ formatRupiah(selectedOption.fee) }}</span>
              </div>

              <button
                v-if="options.length > 1"
                type="button"
                class="mt-2 text-xs font-bold text-emerald-700 underline underline-offset-2"
                :aria-expanded="showCouriers"
                @click="showCouriers = !showCouriers"
              >
                {{ showCouriers ? 'Sembunyikan pilihan kurir' : 'Ganti kurir' }}
              </button>

              <div v-if="showCouriers && options.length > 1" class="mt-2 grid gap-2">
                <label
                  v-for="option in options"
                  :key="optionKey(option)"
                  class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border p-3 transition"
                  :class="optionKey(option) === selectedOptionKey ? 'border-emerald-600 bg-emerald-50' : 'border-neutral-200 hover:bg-neutral-50'"
                >
                  <span class="flex items-center gap-3">
                    <input v-model="selectedOptionKey" type="radio" :value="optionKey(option)" class="h-4 w-4 accent-emerald-700" />
                    <span>
                      <span class="block text-sm font-bold">{{ option.courierName }} · {{ option.courierService }}</span>
                      <span v-if="option.etd" class="block text-xs text-neutral-500">Estimasi {{ option.etd }}</span>
                    </span>
                  </span>
                  <span class="shrink-0 text-sm font-bold text-neutral-900">{{ formatRupiah(option.fee) }}</span>
                </label>
              </div>
            </template>
          </div>
        </fieldset>

        <!-- 4. Data pembeli -->
        <fieldset class="card p-4 sm:p-5">
          <legend class="sr-only">Data pembeli</legend>
          <p v-if="!auth.isAuthenticated" class="mt-1 text-xs text-neutral-500">
            Pesan tanpa akun.
            <RouterLink
              :to="{ name: 'login', query: { redirect: '/checkout' } }"
              class="font-semibold text-emerald-700 underline underline-offset-2"
            >
              Sudah punya akun? Masuk
            </RouterLink>
          </p>

          <div class="mt-3 grid gap-3">
            <div class="grid gap-1.5">
              <label for="recipientName" class="text-sm font-semibold">{{ isDelivery ? 'Nama penerima' : 'Nama' }}</label>
              <input
                id="recipientName"
                v-model="form.recipientName"
                type="text"
                autocomplete="name"
                :class="inputClass('recipientName')"
                :aria-invalid="!!showError('recipientName')"
                aria-describedby="recipientName-error"
                @blur="touched.recipientName = true"
              />
              <p id="recipientName-error" class="empty:hidden text-xs text-red-600" role="alert">{{ showError('recipientName') }}</p>
            </div>

            <div class="grid gap-1.5">
              <label for="phone" class="text-sm font-semibold">Nomor HP</label>
              <input
                id="phone"
                v-model="form.phone"
                type="tel"
                inputmode="tel"
                autocomplete="tel"
                placeholder="081234567890"
                :class="inputClass('phone')"
                :aria-invalid="!!showError('phone')"
                aria-describedby="phone-error"
                @blur="touched.phone = true"
              />
              <p id="phone-error" class="empty:hidden text-xs text-red-600" role="alert">{{ showError('phone') }}</p>
            </div>

            <div v-if="showNote || form.note" class="grid gap-1.5">
              <label for="note" class="flex items-center justify-between text-sm font-semibold">
                <span>Catatan <span class="font-normal text-neutral-400">(opsional)</span></span>
                <span class="text-xs font-normal tabular-nums text-neutral-400">{{ form.note.length }}/500</span>
              </label>
              <input
                id="note"
                v-model="form.note"
                type="text"
                placeholder="Contoh: tanpa bawang, titip ke satpam"
                :class="inputClass('note')"
                :aria-invalid="!!showError('note')"
                aria-describedby="note-error"
                @blur="touched.note = true"
              />
              <p id="note-error" class="empty:hidden text-xs text-red-600" role="alert">{{ showError('note') }}</p>
            </div>
            <button
              v-else
              type="button"
              class="justify-self-start text-xs font-bold text-emerald-700 underline underline-offset-2"
              @click="showNote = true"
            >
              + Tambah catatan
            </button>
          </div>
        </fieldset>

        <p v-if="submitError" class="rounded-xl bg-red-50 px-3 py-2.5 text-sm text-red-700 lg:hidden" role="alert">
          {{ submitError }}
        </p>
      </form>

      <!-- Ringkasan (desktop) -->
      <aside class="card hidden h-fit p-5 lg:sticky lg:top-24 lg:block" aria-label="Ringkasan pembayaran">
        <h2 class="text-lg font-bold text-emerald-950">Periksa pesanan</h2>
        <p class="mt-2 font-semibold">{{ isDelivery ? 'Pengiriman' : 'Ambil sendiri' }} · {{ cart.totalQuantity }} item</p>
        <dl class="mt-4 grid gap-2 text-sm">
          <div class="flex justify-between text-neutral-600">
            <dt>Harga menu</dt>
            <dd class="font-semibold text-neutral-900">{{ formatRupiah(cart.subtotal) }}</dd>
          </div>
          <div class="flex justify-between text-neutral-600">
            <dt>Ongkos kirim</dt>
            <dd class="font-semibold" :class="deliveryFee === 0 ? 'text-emerald-700' : 'text-neutral-900'">
              {{ isDelivery ? (selectedOption ? formatRupiah(deliveryFee) : 'Belum dipilih') : 'Ambil sendiri' }}
            </dd>
          </div>
        </dl>
        <div class="mt-4 flex items-baseline justify-between border-t border-neutral-100 pt-4">
          <span class="text-base font-bold text-neutral-900">{{ isDelivery && !selectedOption ? 'Belum termasuk ongkir' : 'Total' }}</span>
          <span class="text-2xl font-extrabold text-tomato" aria-live="polite">{{ formatRupiah(total) }}</span>
        </div>

        <p v-if="submitError" class="mt-4 rounded-xl bg-red-50 px-3 py-2.5 text-sm text-red-700" role="alert">{{ submitError }}</p>

        <button type="button" class="btn-primary mt-5 w-full" :disabled="submitting || branchClosed || !!pending || needsSignIn" @click="submit">
          <span v-if="submitting" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" aria-hidden="true" />
          {{ submitting ? 'Memproses pesanan…' : branchClosed ? 'Cabang sedang tutup' : 'Buat pesanan' }}
        </button>
      </aside>
    </div>

    <!-- Bar bawah (mobile): total + satu tombol -->
    <div
      v-if="cart.items.length > 0"
      class="fixed inset-x-0 bottom-0 z-20 border-t border-black/[0.06] bg-white/95 px-4 pb-[max(0.75rem,env(safe-area-inset-bottom))] pt-3 backdrop-blur-md lg:hidden"
    >
      <div class="mx-auto flex max-w-xl items-center justify-between gap-3">
        <div class="min-w-0">
          <p class="text-sm font-semibold text-neutral-700">
            {{ isDelivery ? (selectedOption ? 'Total termasuk ongkir' : 'Belum termasuk ongkir') : 'Total ambil sendiri' }}
          </p>
          <p class="text-xl font-extrabold leading-tight text-tomato" aria-live="polite">{{ formatRupiah(total) }}</p>
        </div>
        <button type="button" class="btn-primary shrink-0 px-7" :disabled="submitting || branchClosed || !!pending || needsSignIn" @click="submit">
          <span v-if="submitting" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" aria-hidden="true" />
          {{ submitting ? 'Memproses…' : branchClosed ? 'Cabang tutup' : 'Buat pesanan' }}
        </button>
      </div>
    </div>
  </section>
</template>
