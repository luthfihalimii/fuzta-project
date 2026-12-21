<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { ApiError } from '@/api/client'
import PageHeader from '@/components/common/PageHeader.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import { orderService } from '@/services/orderService'
import { useAuthStore } from '@/stores/auth'
import { useOrderStore } from '@/stores/order'
import type { Order } from '@/types/order'
import { securePaymentUrl } from '@/utils/paymentUrl'
import { formatRupiah } from '@/utils/format'

const route = useRoute()
const auth = useAuthStore()
const orderStore = useOrderStore()
const order = ref<Order | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const token = computed(() => String(route.params.token ?? ''))

/** `?new=1` = baru saja membuat pesanan (menggantikan halaman "Sukses" yang lama). */
const isNew = computed(() => route.query.new === '1')

/** Data pesanan yang baru dibuat di sesi ini (berisi link bayar), bila token cocok. */
const placed = computed(() => (orderStore.lastOrder?.token === token.value ? orderStore.lastOrder : null))
const clock = ref(Date.now())
const expiresAt = computed(() => Date.parse(placed.value?.paymentExpiresAt ?? ''))
const paymentExpired = computed(() => expiresAt.value <= clock.value)
const paymentUrl = computed(() => paymentExpired.value ? null : securePaymentUrl(placed.value?.paymentUrl))
const paymentAttempt = computed(() => {
  const customerId = auth.user?.id ?? null
  const attempt = orderStore.pendingCheckout(customerId)
  return attempt?.token === token.value ? attempt : orderStore.invoiceCheckout(token.value, customerId)
})
const showRecovery = computed(() => paymentExpired.value || route.query.payment === 'unavailable' || (!!paymentAttempt.value && !paymentUrl.value))
const retryingPayment = ref(false)
const paymentError = ref('')
const paymentNeedsSignIn = ref(false)

function guardPaymentLink(event: MouseEvent): void {
  clock.value = Date.now()
  if (paymentExpired.value) event.preventDefault()
}

async function retryPayment(): Promise<void> {
  const attempt = paymentAttempt.value
  if (!attempt || retryingPayment.value) return

  if (attempt.customerId !== (auth.user?.id ?? null)) {
    paymentError.value = 'Gunakan akun yang sama seperti saat membuat pesanan.'
    return
  }

  retryingPayment.value = true
  paymentError.value = ''
  try {
    const result = await orderService.createOrder(attempt.payload, attempt.key)
    orderStore.setLastOrder(result)
    orderStore.setInvoiceCheckout(result.token, result.paymentUrl ? attempt : null)
    if (orderStore.pendingCheckout(attempt.customerId)?.token === result.token) {
      orderStore.setPendingCheckout(attempt.customerId, null)
    }
    if (token.value === result.token) order.value = result.order
  } catch (e) {
    if (e instanceof ApiError && e.status === 401) paymentNeedsSignIn.value = true
    paymentError.value = e instanceof ApiError && e.status === 401
      ? 'Sesi berakhir. Masuk kembali untuk melanjutkan pembayaran.'
      : e instanceof ApiError ? e.message : 'Pembayaran online belum tersedia. Coba lagi.'
    if (e instanceof ApiError && e.status === 422) await load(true)
  } finally {
    retryingPayment.value = false
  }
}

interface Step {
  key: string
  label: string
  icon: string
}

const statusSteps: Step[] = [
  { key: 'queued', label: 'Antrian', icon: '🧾' },
  { key: 'accepted', label: 'Diterima', icon: '👍' },
  { key: 'preparing', label: 'Disiapkan', icon: '🔥' },
  { key: 'ready', label: 'Siap', icon: '🍕' },
  { key: 'completed', label: 'Selesai', icon: '✅' },
]

const statusLabels: Record<string, string> = {
  queued: 'Antrian',
  accepted: 'Diterima',
  preparing: 'Disiapkan',
  ready: 'Siap',
  completed: 'Selesai',
  cancelled: 'Dibatalkan',
}
const paymentLabels: Record<string, string> = {
  unpaid: 'Belum dibayar',
  pending: 'Menunggu pembayaran',
  paid: 'Lunas',
  voided: 'Dibatalkan',
}

const activeIndex = computed(() => {
  if (!order.value) return -1
  if (order.value.status === 'cancelled') return -1
  return statusSteps.findIndex((step) => step.key === order.value!.status)
})

/** Waktu ISO dari backend dalam UTC → tampilkan di zona Asia/Jakarta. */
const formattedDate = computed(() => {
  if (!order.value?.createdAt) return '—'
  const date = new Date(order.value.createdAt)
  if (Number.isNaN(date.getTime())) return order.value.createdAt
  return new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Jakarta',
  }).format(date)
})

/** Status final: polling dihentikan agar tidak membebani server. */
const isFinal = computed(
  () => order.value?.status === 'completed' || order.value?.status === 'cancelled',
)

const lastUpdated = ref<Date | null>(null)
const refreshing = ref(false)
let pollTimer: ReturnType<typeof setInterval> | undefined

const POLL_MS = 15_000

async function load(silent = false): Promise<void> {
  if (!silent) loading.value = true
  if (silent) refreshing.value = true
  error.value = null

  try {
    order.value = await orderService.getOrder(token.value)
    lastUpdated.value = new Date()
    if (paymentAttempt.value && (order.value.paymentStatus === 'paid' || order.value.status === 'cancelled')) {
      const customerId = paymentAttempt.value.customerId
      if (orderStore.pendingCheckout(customerId)?.token === token.value) orderStore.setPendingCheckout(customerId, null)
      orderStore.setInvoiceCheckout(token.value, null)
    }
  } catch (e) {
    // Pesanan yang baru dibuat di perangkat ini: tampilkan salinannya selagi server belum terjangkau
    // (juga dipakai mode demo, yang tidak punya endpoint lacak).
    if (!order.value && placed.value) {
      order.value = placed.value.order
    } else if (!silent || !order.value) {
      // Saat polling berjalan, jangan hapus data yang sudah tampil hanya
      // karena satu request gagal; cukup tandai.
      error.value = e instanceof ApiError ? e.message : 'Gagal memuat pesanan.'
    }
  } finally {
    loading.value = false
    refreshing.value = false
  }
}

function startPolling(): void {
  stopPolling()
  pollTimer = setInterval(() => {
    clock.value = Date.now()
    if (isFinal.value || document.hidden) return
    void load(true)
  }, POLL_MS)
}

function stopPolling(): void {
  if (pollTimer) clearInterval(pollTimer)
  pollTimer = undefined
}

const shareNote = ref<string | null>(null)

/** Bagikan tautan lacak (WhatsApp dll.); bila tidak didukung, salin ke papan klip. */
async function shareLink(): Promise<void> {
  const url = `${window.location.origin}${route.path}`
  shareNote.value = null
  try {
    if (navigator.share) {
      await navigator.share({ title: 'Pesanan Pizza Fuzta', text: 'Pantau pesananku:', url })
      return
    }
    await navigator.clipboard.writeText(url)
    shareNote.value = 'Tautan disalin.'
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') return // user menutup lembar bagikan
    shareNote.value = 'Tidak bisa menyalin. Salin tautan dari bilah alamat browser.'
  }
}

const updatedLabel = computed(() => {
  if (!lastUpdated.value) return ''
  return new Intl.DateTimeFormat('id-ID', {
    timeStyle: 'short',
    timeZone: 'Asia/Jakarta',
  }).format(lastUpdated.value)
})

onMounted(async () => {
  await load()
  if (!isFinal.value) startPolling()
})

onBeforeUnmount(stopPolling)

watch(isFinal, (final) => {
  if (final) stopPolling()
})
</script>

<template>
  <section class="container-page max-w-2xl py-10">
    <div
      v-if="isNew && order"
      class="relative mb-5 overflow-hidden rounded-card bg-emerald-50 px-5 py-6 text-center ring-1 ring-emerald-100"
      role="status"
    >
      <div class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-white text-4xl shadow-soft animate-pop-in" aria-hidden="true">🎉</div>
      <h1 class="mt-3 text-2xl font-extrabold text-emerald-950">Pesanan diterima!</h1>
      <p class="lede mx-auto mt-1.5 max-w-xs">
        Terima kasih, <strong class="font-semibold text-neutral-800">{{ order.customerName }}</strong>. Pizza kamu segera kami siapkan.
      </p>
    </div>
    <PageHeader
      v-else
      align="left"
      eyebrow="Lacak"
      title="Status pesanan"
      subtitle="Halaman ini bisa dibuka tanpa masuk. Simpan tautannya."
    />

    <!-- Bayar -->
    <template v-if="order && order.paymentStatus !== 'paid' && order.status !== 'cancelled'">
      <a
        v-if="paymentUrl"
        :href="paymentUrl"
        target="_blank"
        rel="noopener noreferrer"
        class="btn-primary mb-4 w-full py-4 text-base"
        @click="guardPaymentLink"
      >
        Bayar sekarang · {{ formatRupiah(order.total) }}
      </a>
      <p
        v-else-if="placed?.payAtCounter && order.channel === 'takeaway' && !showRecovery"
        class="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm leading-relaxed text-amber-800 ring-1 ring-amber-200"
        role="status"
      >
        Pembayaran online belum tersedia. Sebutkan nomor pesanan <strong>{{ order.orderNumber }}</strong> ke kasir untuk membayar.
      </p>
      <p v-else-if="isNew && !showRecovery" role="status" class="mb-4 text-sm">Hubungi cabang dan sebutkan nomor pesanan untuk memeriksa pembayaran.</p>
    </template>

    <section
      v-if="!loading && order && order.paymentStatus !== 'paid' && order.status !== 'cancelled' && !paymentUrl && showRecovery"
      class="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200"
      aria-label="Pemulihan pembayaran"
    >
      <p role="status">{{ paymentExpired ? 'Tautan pembayaran kedaluwarsa.' : 'Tautan pembayaran belum tersedia.' }}</p>
      <RouterLink
        v-if="paymentNeedsSignIn"
        :to="{ name: 'login', query: { redirect: route.fullPath } }"
        class="btn-primary mt-3"
      >
        Masuk untuk melanjutkan pembayaran
      </RouterLink>
      <button v-else-if="paymentAttempt" type="button" class="btn-primary mt-3 enabled:cursor-pointer" :disabled="retryingPayment" @click="retryPayment">
        {{ retryingPayment ? 'Memuat pembayaran…' : 'Coba lagi pembayaran' }}
      </button>
      <p v-else class="mt-2">Hubungi cabang dan sebutkan nomor pesanan.</p>
      <p v-if="paymentError" class="mt-2" role="alert">{{ paymentError }}</p>
    </section>

    <div v-if="loading" class="card h-64 animate-pulse" aria-busy="true" />

    <EmptyState v-else-if="error" emoji="🔎" title="Pesanan tidak ditemukan" :description="error">
      <button class="btn-primary" @click="load()">Coba lagi</button>
      <RouterLink :to="{ name: 'menu' }" class="btn-ghost">Kembali ke menu</RouterLink>
    </EmptyState>

    <template v-else-if="order">
      <div class="card overflow-hidden">
        <!-- Kepala kartu -->
        <div class="relative bg-basil-glow p-6 text-white">
          <div class="pointer-events-none absolute inset-0 bg-grain opacity-50" aria-hidden="true" />
          <div class="relative flex flex-wrap items-start justify-between gap-4">
            <div>
              <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-amber-300">Nomor pesanan</p>
              <p class="mt-1 text-xl font-extrabold tracking-wide">{{ order.orderNumber }}</p>
              <p class="mt-1 text-xs text-white/60">Dibuat {{ formattedDate }}</p>
            </div>
            <span
              class="rounded-full px-3.5 py-1.5 text-xs font-bold"
              :class="order.status === 'cancelled' ? 'bg-red-500 text-white' : 'bg-amber-400 text-emerald-950'"
            >
              {{ statusLabels[order.status] ?? order.status }}
            </span>
          </div>
        </div>

        <!-- Progres -->
        <div v-if="order.status !== 'cancelled'" class="p-6">
          <ol class="grid gap-0">
            <li
              v-for="(step, index) in statusSteps"
              :key="step.key"
              class="relative flex gap-4 pb-6 last:pb-0"
            >
              <!-- garis vertikal -->
              <span
                v-if="index < statusSteps.length - 1"
                class="absolute left-[1.1rem] top-9 h-[calc(100%-1.5rem)] w-0.5 rounded-full"
                :class="index < activeIndex ? 'bg-emerald-500' : 'bg-neutral-200'"
                aria-hidden="true"
              />

              <span
                class="relative z-10 grid h-9 w-9 shrink-0 place-items-center rounded-full text-sm transition duration-300"
                :class="{
                  'scale-110 bg-emerald-800 text-white shadow-glow': index === activeIndex,
                  'bg-emerald-100 text-emerald-700': index < activeIndex,
                  'bg-neutral-100 text-neutral-400': index > activeIndex,
                }"
                :aria-current="index === activeIndex ? 'step' : undefined"
              >
                {{ step.icon }}
              </span>

              <div class="min-w-0 pt-1.5">
                <p
                  class="text-sm font-bold"
                  :class="index <= activeIndex ? 'text-emerald-950' : 'text-neutral-400'"
                >
                  {{ step.label }}
                </p>
                <p v-if="index === activeIndex" class="text-xs text-neutral-500" aria-live="polite">
                  Sedang di tahap ini
                </p>
              </div>
            </li>
          </ol>
        </div>

        <!-- Rincian -->
        <div class="border-t border-neutral-100 p-6">
          <dl class="grid gap-2.5 text-sm">
            <div class="flex justify-between gap-3">
              <dt class="text-neutral-500">Pembayaran</dt>
              <dd
                class="font-semibold"
                :class="order.paymentStatus === 'paid' ? 'text-emerald-700' : 'text-amber-700'"
              >
                {{ paymentLabels[order.paymentStatus] ?? order.paymentStatus }}
              </dd>
            </div>
            <div class="flex justify-between">
              <dt class="text-neutral-500">Cara ambil</dt>
              <dd class="font-semibold">{{ order.channel === 'delivery' ? 'Diantar' : 'Ambil sendiri' }}</dd>
            </div>
            <div v-if="order.courierName" class="flex justify-between gap-3">
              <dt class="text-neutral-500">Kurir</dt>
              <dd class="font-semibold">{{ order.courierName }} · {{ order.courierService }}</dd>
            </div>
            <div v-if="order.deliveryStatus" class="flex justify-between">
              <dt class="text-neutral-500">Status kirim</dt>
              <dd class="font-semibold">
                {{ ['booking_unknown', 'status_unknown'].includes(order.deliveryStatus) ? 'Status kurir sedang diperiksa' : order.deliveryStatus }}
              </dd>
            </div>
            <div v-if="order.deliveryAddress" class="flex justify-between gap-3">
              <dt class="shrink-0 text-neutral-500">Alamat</dt>
              <dd class="text-right">{{ order.deliveryAddress }}</dd>
            </div>
          </dl>

          <dl class="mt-4 grid gap-2 border-t border-neutral-100 pt-4 text-sm">
            <div class="flex justify-between">
              <dt class="text-neutral-500">Subtotal</dt>
              <dd class="font-semibold">{{ formatRupiah(order.subtotal) }}</dd>
            </div>
            <div class="flex justify-between">
              <dt class="text-neutral-500">Ongkir</dt>
              <dd class="font-semibold">{{ formatRupiah(order.deliveryFee) }}</dd>
            </div>
            <div class="flex justify-between border-t border-neutral-100 pt-2">
              <dt class="font-bold">Total</dt>
              <dd class="text-lg font-extrabold text-tomato">{{ formatRupiah(order.total) }}</dd>
            </div>
          </dl>

          <a
            v-if="order.trackingUrl"
            :href="order.trackingUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="btn-amber mt-4 w-full"
          >
            Lacak pengiriman
          </a>
        </div>
      </div>

      <!-- Rincian item -->
      <div class="card mt-4 p-6">
        <h2 class="text-base font-bold text-emerald-950">Rincian</h2>
        <ul class="mt-4 grid gap-3 text-sm">
          <li v-for="(item, index) in order.items" :key="index" class="flex justify-between gap-3">
            <span class="min-w-0">
              <span class="block font-semibold text-neutral-800">
                <span class="text-emerald-800">{{ item.quantity }}×</span> {{ item.productName }}
              </span>
              <span v-if="item.variantName" class="block text-xs text-neutral-500">Varian {{ item.variantName }}</span>
              <span v-for="modifier in item.modifiers" :key="modifier.name" class="block text-xs text-neutral-500">
                + {{ modifier.name }} ({{ formatRupiah(modifier.priceDelta) }})
              </span>
              <span v-if="item.note" class="block text-xs italic text-neutral-500">“{{ item.note }}”</span>
            </span>
            <span class="shrink-0 font-semibold">{{ formatRupiah(item.lineTotal) }}</span>
          </li>
        </ul>
      </div>

      <div class="mt-4 flex flex-wrap items-center gap-2">
        <button class="btn-ghost" :disabled="refreshing" @click="load()">
          <span v-if="refreshing" class="h-3.5 w-3.5 animate-spin rounded-full border-2 border-neutral-300 border-t-emerald-700" aria-hidden="true" />
          {{ refreshing ? 'Memuat…' : 'Muat ulang status' }}
        </button>
        <button type="button" class="btn-ghost" @click="shareLink">Bagikan tautan</button>
        <RouterLink v-if="auth.isAuthenticated" :to="{ name: 'orders' }" class="btn-ghost">Riwayat pesanan</RouterLink>
        <RouterLink :to="{ name: 'menu' }" class="btn-ghost">Pesan lagi</RouterLink>
      </div>
      <p v-if="shareNote" class="mt-2 text-xs text-neutral-500" role="status">{{ shareNote }}</p>

      <!-- Ajakan daftar: SETELAH pesanan selesai, bukan sebelum -->
      <div v-if="isNew && !auth.isAuthenticated" class="card mt-4 flex flex-wrap items-center justify-between gap-3 p-4">
        <p class="max-w-xs text-sm leading-relaxed text-neutral-600">
          <strong class="font-bold text-emerald-950">Mau lebih cepat lain kali?</strong>
          Daftar untuk menyimpan alamat dan melihat riwayat pesanan.
        </p>
        <RouterLink :to="{ name: 'register', query: { redirect: route.path } }" class="btn-amber px-5 py-2.5">Daftar</RouterLink>
      </div>

      <p class="mt-3 text-center text-xs text-neutral-500" aria-live="polite">
        <template v-if="isFinal">Status pesanan sudah final.</template>
        <template v-else>Diperbarui otomatis tiap 15 detik<span v-if="updatedLabel"> · terakhir {{ updatedLabel }}</span></template>
      </p>
    </template>
  </section>
</template>
