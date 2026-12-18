import { computed, ref, watch } from 'vue'
import { defineStore } from 'pinia'
import { useMock } from '@/config/env'
import { useCartStore } from '@/stores/cart'
import { productService } from '@/services/productService'
import type { Branch } from '@/types/branch'
import type { Fulfillment } from '@/types/order'

const BRANCH_KEY = 'pf_branch'
const MODE_KEY = 'pf_fulfillment'

/** Cabang palsu agar alur demo (VITE_USE_MOCK=true) tetap bisa sampai akhir. */
const DEMO_BRANCH: Branch = {
  id: '1',
  code: 'DEMO',
  name: 'Cabang Demo',
  address: null,
  phone: null,
  opensAt: '10:00',
  closesAt: '22:00',
  isOpen: true,
  supportsDelivery: true,
}

function read(key: string): string | null {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}

function write(key: string, value: string): void {
  try {
    localStorage.setItem(key, value)
  } catch {
    // storage penuh/diblokir: pilihan hanya berlaku selama sesi
  }
}

/**
 * Cabang + cara pengambilan dipilih SEKALI di awal (bar di bawah header),
 * bukan lagi di tengah checkout. Menu, ongkir, dan pesanan semuanya memakai
 * pilihan ini.
 */
export const useBranchStore = defineStore('branch', () => {
  const cart = useCartStore()
  const branches = ref<Branch[]>([])
  const selectedId = ref<string>(read(BRANCH_KEY) ?? '')
  const fulfillment = ref<Fulfillment>(read(MODE_KEY) === 'delivery' ? 'delivery' : 'pickup')
  const loading = ref(false)
  const loaded = ref(false)
  const error = ref<string | null>(null)
  let inflight: Promise<void> | null = null

  const selected = computed(() => branches.value.find((b) => b.id === selectedId.value) ?? null)
  const deliveryAvailable = computed(() => selected.value?.supportsDelivery === true)

  /** Aman dipanggil berulang dari banyak komponen: request berjalan hanya sekali. */
  function load(force = false, { preserveSelection = false } = {}): Promise<void> {
    if (loaded.value && !force) return Promise.resolve()
    if (inflight) return inflight

    loading.value = true
    error.value = null

    inflight = (async () => {
      try {
        let list = await productService.getBranches()
        if (list.length === 0 && useMock) list = [DEMO_BRANCH]
        branches.value = list

        const keepBranch = cart.totalQuantity > 0 || (preserveSelection && selectedId.value !== '')
        if (!keepBranch && !list.some((b) => b.id === selectedId.value)) {
          const preferred = list.find((b) => b.isOpen) ?? list[0]
          selectedId.value = preferred?.id ?? ''
        }
        loaded.value = true
      } catch (e) {
        error.value = e instanceof Error ? e.message : 'Gagal memuat cabang.'
      } finally {
        loading.value = false
        inflight = null
      }
    })()

    return inflight
  }

  function select(id: string): void {
    selectedId.value = id
  }

  function setFulfillment(mode: Fulfillment): void {
    fulfillment.value = mode
  }

  watch(
    selectedId,
    (id) => {
      if (!id) return
      write(BRANCH_KEY, id)
      productService.setDefaultBranch(id)
    },
    { immediate: true },
  )

  watch(fulfillment, (mode) => write(MODE_KEY, mode))

  // Cabang yang tidak melayani pengiriman: kembali ke ambil sendiri.
  watch([deliveryAvailable, loaded], () => {
    if (loaded.value && !deliveryAvailable.value && fulfillment.value === 'delivery') {
      fulfillment.value = 'pickup'
    }
  })

  return {
    branches,
    selectedId,
    selected,
    fulfillment,
    deliveryAvailable,
    loading,
    loaded,
    error,
    load,
    select,
    setFulfillment,
  }
})
