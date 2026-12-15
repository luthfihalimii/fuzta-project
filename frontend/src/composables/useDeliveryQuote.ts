import { computed, ref, watch, type Ref } from 'vue'
import { ApiError } from '@/api/client'
import { deliveryService } from '@/services/deliveryService'
import { orderService } from '@/services/orderService'
import type { Area } from '@/types/delivery'
import type { Fulfillment, OrderItemPayload, QuoteOption } from '@/types/order'

const optionKey = (option: QuoteOption): string => `${option.courierName}|${option.courierService}`
const SEARCH_DEBOUNCE_MS = 400

interface UseDeliveryQuoteOptions {
  branchId: Ref<string>
  branchOpen: Ref<boolean>
  fulfillment: Ref<Fulfillment>
  items: Ref<OrderItemPayload[]>
}

/**
 * Logika pencarian area + quote ongkir untuk CheckoutView.
 * Kurir termurah dipilih otomatis; quote dihitung ulang saat isi keranjang berubah.
 *
 * Dipisah dari komponen supaya alur checkout tidak lagi menumpuk di satu file,
 * dan supaya aturan "pickup selalu gratis, delivery butuh area" hanya ada di
 * satu tempat.
 */
export function useDeliveryQuote({ branchId, branchOpen, fulfillment, items }: UseDeliveryQuoteOptions) {
  const areaQuery = ref('')
  const areas = ref<Area[]>([])
  const areasLoading = ref(false)
  const areasError = ref<string | null>(null)
  const selectedArea = ref<Area | null>(null)

  const options = ref<QuoteOption[]>([])
  const quoteLoading = ref(false)
  const quoteError = ref<string | null>(null)
  const selectedOptionKey = ref('')

  let searchTimer: ReturnType<typeof setTimeout> | undefined
  let requestId = 0

  const selectedOption = computed(
    () => options.value.find((option) => optionKey(option) === selectedOptionKey.value) ?? null,
  )

  /** Pickup selalu 0; delivery mengikuti kurir terpilih. */
  const deliveryFee = computed(() =>
    fulfillment.value === 'delivery' ? (selectedOption.value?.fee ?? 0) : 0,
  )

  function resetArea(): void {
    selectedArea.value = null
    areas.value = []
    areasError.value = null
    selectedOptionKey.value = ''
  }

  /** Dipakai saat prefill dari alamat tersimpan (backend hanya simpan area_id). */
  function setAreaById(areaId: string, addressLabel: string): void {
    cancelAreaSearch()
    const name = `Area tersimpan · ${addressLabel}`
    selectedArea.value = { id: areaId, name, city: null, province: null, postalCode: null }
    areaQuery.value = name
    areas.value = []
    areasError.value = null
  }

  function cancelAreaSearch(): void {
    clearTimeout(searchTimer)
    requestId += 1
    areasLoading.value = false
  }

  function onAreaInput(value: string): void {
    cancelAreaSearch()
    areaQuery.value = value
    resetArea()

    if (value.trim().length < 2) return

    searchTimer = setTimeout(async () => {
      const current = ++requestId
      areasLoading.value = true
      try {
        const found = await deliveryService.searchAreas(value)
        if (current !== requestId) return
        areas.value = found
        if (found.length === 0) areasError.value = 'Area tidak ditemukan. Coba kata kunci lain.'
      } catch (e) {
        if (current !== requestId) return
        areasError.value = e instanceof Error ? e.message : 'Gagal mencari area.'
      } finally {
        if (current === requestId) areasLoading.value = false
      }
    }, SEARCH_DEBOUNCE_MS)
  }

  function pickArea(area: Area): void {
    cancelAreaSearch()
    selectedArea.value = area
    areaQuery.value = [area.name, area.city].filter(Boolean).join(', ')
    areas.value = []
    areasError.value = null
  }

  let quoteRequestId = 0

  async function loadQuote(): Promise<void> {
    const current = ++quoteRequestId
    // Pilihan kurir sebelumnya dipertahankan bila masih tersedia (mis. setelah jumlah item berubah).
    const previousKey = selectedOptionKey.value

    options.value = []
    selectedOptionKey.value = ''
    quoteError.value = null
    quoteLoading.value = false

    if (fulfillment.value === 'pickup') {
      options.value = [{ courierName: 'Ambil sendiri', courierService: 'pickup', fee: 0, etd: null }]
      selectedOptionKey.value = optionKey(options.value[0])
      return
    }

    if (!branchOpen.value || !branchId.value || !selectedArea.value) return

    quoteLoading.value = true
    try {
      const found = await orderService.quote({
        branch_id: Number(branchId.value),
        fulfillment: 'delivery',
        destination_area_id: selectedArea.value.id,
        items: items.value,
      })
      if (current !== quoteRequestId) return

      // Termurah lebih dulu: itu yang dipilih otomatis supaya pembeli tidak perlu memilih kurir.
      const sorted = [...found].sort((a, b) => a.fee - b.fee)
      options.value = sorted
      const keep = sorted.find((option) => optionKey(option) === previousKey)
      if (keep) selectedOptionKey.value = optionKey(keep)
      else if (sorted.length > 0) selectedOptionKey.value = optionKey(sorted[0])
    } catch (e) {
      if (current !== quoteRequestId) return
      quoteError.value = e instanceof ApiError ? e.message : 'Gagal menghitung ongkir.'
    } finally {
      if (current === quoteRequestId) quoteLoading.value = false
    }
  }

  watch([fulfillment, selectedArea, branchId, branchOpen, items], loadQuote, { immediate: true })

  return {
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
    resetArea,
    loadQuote,
  }
}
