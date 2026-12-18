<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { ApiError } from '@/api/client'
import PageHeader from '@/components/common/PageHeader.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import { orderService, type ReorderPreview } from '@/services/orderService'
import { useBranchStore } from '@/stores/branch'
import { useCartStore } from '@/stores/cart'
import type { OrderSummary, PageMeta } from '@/types/order'
import { formatRupiah } from '@/utils/format'

const orders = ref<OrderSummary[]>([])
const meta = ref<PageMeta | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const branch = useBranchStore()
const cart = useCartStore()
const reorderToken = ref<string | null>(null)
const preview = ref<ReorderPreview | null>(null)
const previewLoading = ref(false)
const previewError = ref<string | null>(null)
const addedToken = ref<string | null>(null)
const reorderLines = computed(() => preview.value?.items.flatMap((item) => item.current ? [item.current] : []) ?? [])
const needsBranchSelection = computed(() => branch.loaded && !branch.error && !branch.selected && branch.branches.length > 0)
let previewRequest = 0
let previewTrigger: HTMLElement | null = null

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

/** Warna chip status agar mudah dipindai. */
const statusTone = (status: string): string =>
  ({
    queued: 'bg-amber-100 text-amber-900',
    accepted: 'bg-sky-100 text-sky-900',
    preparing: 'bg-orange-100 text-orange-900',
    ready: 'bg-emerald-100 text-emerald-950',
    completed: 'bg-emerald-700 text-white',
    cancelled: 'bg-red-100 text-red-800',
  })[status] ?? 'bg-neutral-100 text-neutral-700'

function formatDate(value: string | null): string {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return value
  return new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Jakarta',
  }).format(date)
}

async function load(page = 1): Promise<void> {
  closePreview()
  addedToken.value = null
  loading.value = true
  error.value = null
  try {
    const res = await orderService.history(page)
    orders.value = res.orders
    meta.value = res.meta
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : 'Gagal memuat riwayat pesanan.'
  } finally {
    loading.value = false
  }
}

function closePreview(restoreFocus = false): void {
  previewRequest += 1
  reorderToken.value = null
  preview.value = null
  previewError.value = null
  previewLoading.value = false
  if (restoreFocus) previewTrigger?.focus()
  previewTrigger = null
}

async function loadPreview(token: string): Promise<void> {
  const request = ++previewRequest
  preview.value = null
  previewError.value = null
  previewLoading.value = true

  try {
    await branch.load(true, { preserveSelection: true })
    if (request !== previewRequest) return
    if (branch.error) throw new Error(branch.error)
    if (!branch.selected) {
      throw new Error(needsBranchSelection.value ? 'Cabang yang tersimpan sudah tidak aktif.' : 'Belum ada cabang aktif.')
    }

    const result = await orderService.previewReorder(token, branch.selected.id)
    if (request === previewRequest) preview.value = result
  } catch (e) {
    if (request === previewRequest) {
      previewError.value = e instanceof Error ? e.message : 'Gagal memeriksa ketersediaan item.'
    }
  } finally {
    if (request === previewRequest) previewLoading.value = false
  }
}

function togglePreview(token: string, event: MouseEvent): void {
  if (reorderToken.value === token) return closePreview(true)

  previewTrigger = event.currentTarget as HTMLElement
  reorderToken.value = token
  addedToken.value = null
  void loadPreview(token)
  void nextTick(() => document.getElementById(`reorder-heading-${token}`)?.focus())
}

function addReorder(): void {
  if (!preview.value || reorderLines.value.length === 0) return
  if (String(preview.value.branch.id) !== branch.selected?.id) {
    previewError.value = 'Cabang pilihanmu berubah. Buka kembali tinjauan pesanan.'
    return
  }
  if (!cart.addReorder(reorderLines.value)) {
    previewError.value = cart.totalQuantity
      ? 'Keranjang bisa memuat 100 pilihan berbeda, maksimal 99 per pilihan. Kurangi isi keranjang lalu coba lagi.'
      : 'Jumlah pesanan lama melebihi batas keranjang. Pilih jumlah yang kamu inginkan di menu.'
    return
  }

  addedToken.value = reorderToken.value
  closePreview(true)
}

onMounted(() => load())
</script>

<template>
  <section class="container-page max-w-3xl py-10">
    <PageHeader
      align="left"
      eyebrow="Akun"
      title="Riwayat pesanan"
      subtitle="Hanya pesanan yang dibuat saat kamu masuk yang tampil di sini."
    >
      <template #actions>
        <RouterLink :to="{ name: 'menu' }" class="btn-ghost">Lihat menu</RouterLink>
      </template>
    </PageHeader>

    <div v-if="loading" class="grid gap-3" aria-busy="true">
      <div v-for="n in 3" :key="n" class="h-28 animate-pulse rounded-card bg-neutral-200/60" />
    </div>

    <EmptyState
      v-else-if="error"
      emoji="😕"
      title="Gagal memuat riwayat"
      :description="error"
    >
      <button class="btn-primary" @click="load()">Coba lagi</button>
    </EmptyState>

    <EmptyState
      v-else-if="orders.length === 0"
      emoji="🧾"
      title="Belum ada pesanan"
      description="Pesanan yang kamu buat sambil masuk akan muncul di sini."
    >
      <RouterLink :to="{ name: 'menu' }" class="btn-primary">Lihat menu</RouterLink>
    </EmptyState>

    <template v-else>
      <ul class="grid gap-3">
        <li
          v-for="order in orders"
          :key="order.token"
          class="card group p-5 transition duration-300 hover:-translate-y-0.5 hover:shadow-lift"
        >
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="text-sm font-extrabold tracking-wide text-emerald-950">{{ order.orderNumber }}</p>
              <p class="mt-0.5 text-xs text-neutral-500">{{ formatDate(order.createdAt) }}</p>
            </div>
            <span class="rounded-full px-3 py-1 text-[11px] font-bold" :class="statusTone(order.status)">
              {{ statusLabels[order.status] ?? order.status }}
            </span>
          </div>

          <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-2 text-xs sm:grid-cols-3">
            <div>
              <dt class="text-neutral-400">Cara ambil</dt>
              <dd class="mt-0.5 font-semibold text-neutral-800">{{ order.channel === 'delivery' ? 'Diantar' : 'Ambil sendiri' }}</dd>
            </div>
            <div>
              <dt class="text-neutral-400">Pembayaran</dt>
              <dd class="mt-0.5 font-semibold" :class="order.paymentStatus === 'paid' ? 'text-emerald-700' : 'text-amber-700'">
                {{ paymentLabels[order.paymentStatus] ?? order.paymentStatus }}
              </dd>
            </div>
            <div>
              <dt class="text-neutral-400">Total</dt>
              <dd class="mt-0.5 text-sm font-extrabold text-tomato">{{ formatRupiah(order.total) }}</dd>
            </div>
          </dl>

          <div class="mt-3 flex flex-wrap items-center gap-2">
            <RouterLink
              :to="{ name: 'order-status', params: { token: order.token } }"
              class="btn-ghost min-h-11"
            >
              Lihat detail
            </RouterLink>
            <button
              type="button"
              class="btn-ghost min-h-11 cursor-pointer text-emerald-700"
              :aria-expanded="reorderToken === order.token"
              :aria-controls="reorderToken === order.token ? `reorder-${order.token}` : undefined"
              @click="togglePreview(order.token, $event)"
            >
              {{ reorderToken === order.token ? 'Tutup tinjauan' : 'Pesan lagi' }}
            </button>
          </div>

          <div v-if="addedToken === order.token" class="mt-2 flex flex-wrap items-center gap-x-2">
            <p class="text-sm font-semibold text-emerald-800" role="status">Item tersedia sudah masuk keranjang.</p>
            <RouterLink :to="{ name: 'checkout' }" class="btn-ghost min-h-11">Lihat keranjang</RouterLink>
          </div>

          <section
            v-if="reorderToken === order.token"
            :id="`reorder-${order.token}`"
            :aria-labelledby="`reorder-heading-${order.token}`"
            class="mt-3 border-t border-neutral-200 pt-4"
            @keydown.esc="closePreview(true)"
          >
            <h2 :id="`reorder-heading-${order.token}`" class="text-base font-bold text-emerald-950" tabindex="-1">
              Tinjau pesanan ulang
            </h2>
            <p v-if="previewLoading" class="mt-2 text-sm text-neutral-600" role="status">
              Memeriksa harga dan ketersediaan item…
            </p>
            <p v-if="previewError" class="mt-2 text-sm text-red-800" role="alert">{{ previewError }}</p>
            <div v-if="preview" class="mt-2 text-sm text-neutral-700">
              <p>Cabang pilihanmu <strong>{{ preview.branch.name }}</strong>.</p>
              <p v-if="preview.originalBranch.id !== preview.branch.id" class="mt-1 text-amber-900">
                Pesanan sebelumnya dibuat di <strong>{{ preview.originalBranch.name ?? 'cabang lain' }}</strong>.
              </p>
              <p v-if="cart.totalQuantity && reorderLines.length" class="mt-1">
                Item yang tersedia akan ditambahkan ke {{ cart.totalQuantity }} item di keranjangmu.
              </p>

              <ul class="my-3 divide-y divide-neutral-200 border-y border-neutral-200">
                <li v-for="(row, index) in preview.items" :key="index" class="py-2">
                  <p class="break-words font-semibold text-neutral-900">{{ row.quantity }} × {{ row.description }}</p>
                  <template v-if="row.current">
                    <p v-if="row.currentDescription !== row.description">
                      Nama di menu saat ini {{ row.currentDescription }}.
                    </p>
                    <p>Harga sekarang <strong>{{ formatRupiah(row.current.price) }}</strong> per item.</p>
                    <p v-if="row.current.price !== row.previousUnitPrice">Sebelumnya {{ formatRupiah(row.previousUnitPrice) }} per item.</p>
                  </template>
                  <p v-else class="text-amber-900">{{ row.unavailableReason }}</p>
                </li>
              </ul>
              <p v-if="reorderLines.length">Harga dan stok diperiksa kembali saat checkout.</p>
              <p v-else>Belum ada item dari pesanan ini yang bisa ditambahkan.</p>
            </div>
            <div class="mt-3 flex flex-wrap gap-2">
              <RouterLink v-if="previewError && needsBranchSelection" :to="{ name: 'menu' }" class="btn-primary min-h-11">
                Pilih cabang di menu
              </RouterLink>
              <button
                v-else-if="reorderLines.length"
                type="button"
                class="btn-primary min-h-11 cursor-pointer motion-reduce:transition-none"
                @click="addReorder"
              >
                Tambahkan ke keranjang
              </button>
              <button
                v-else-if="previewError && !preview"
                type="button"
                class="btn-primary min-h-11 cursor-pointer motion-reduce:transition-none"
                @click="loadPreview(order.token)"
              >
                Coba lagi
              </button>
              <button type="button" class="btn-ghost min-h-11 cursor-pointer" @click="closePreview(true)">Batal</button>
            </div>
          </section>
        </li>
      </ul>

      <div v-if="meta && meta.lastPage > 1" class="mt-6 flex items-center justify-center gap-3">
        <button class="btn-ghost" :disabled="meta.currentPage <= 1" @click="load(meta.currentPage - 1)">
          Sebelumnya
        </button>
        <span class="text-xs font-semibold text-neutral-500">
          Halaman {{ meta.currentPage }} / {{ meta.lastPage }}
        </span>
        <button class="btn-ghost" :disabled="meta.currentPage >= meta.lastPage" @click="load(meta.currentPage + 1)">
          Berikutnya
        </button>
      </div>
    </template>
  </section>
</template>
