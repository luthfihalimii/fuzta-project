<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { ApiError } from '@/api/client'
import PageHeader from '@/components/common/PageHeader.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import { orderService } from '@/services/orderService'
import type { OrderSummary, PageMeta } from '@/types/order'
import { formatRupiah } from '@/utils/format'

const orders = ref<OrderSummary[]>([])
const meta = ref<PageMeta | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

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
        <RouterLink :to="{ name: 'menu' }" class="btn-primary">Pesan lagi</RouterLink>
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

          <RouterLink
            :to="{ name: 'order-status', params: { token: order.token } }"
            class="mt-4 inline-flex items-center gap-1.5 text-xs font-bold text-emerald-700 transition group-hover:gap-2.5 hover:text-emerald-800"
          >
            Lihat detail
            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M5 12h14M13 6l6 6-6 6" />
            </svg>
          </RouterLink>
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
