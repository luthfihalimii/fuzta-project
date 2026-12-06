<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { ApiError } from '@/api/client'
import PageHeader from '@/components/common/PageHeader.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import { addressService } from '@/services/addressService'
import { deliveryService } from '@/services/deliveryService'
import type { Address, AddressPayload } from '@/types/address'
import type { Area } from '@/types/delivery'
import { isValidPhone, normalizePhone } from '@/utils/phone'

type Field = 'label' | 'recipientName' | 'phone' | 'address' | 'notes'

const addresses = ref<Address[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)

const formOpen = ref(false)
const editingId = ref<string | null>(null)
const saving = ref(false)
const formError = ref<string | null>(null)
const fieldErrors = ref<Record<string, string[]>>({})

const form = reactive<Record<Field, string>>({
  label: '',
  recipientName: '',
  phone: '',
  address: '',
  notes: '',
})
const touched = reactive<Record<Field, boolean>>({
  label: false,
  recipientName: false,
  phone: false,
  address: false,
  notes: false,
})

const makeDefault = ref(false)

/* area */
const areaQuery = ref('')
const areas = ref<Area[]>([])
const areasLoading = ref(false)
const areasError = ref<string | null>(null)
const selectedArea = ref<Area | null>(null)
let areaTimer: ReturnType<typeof setTimeout> | undefined

const atLimit = computed(() => addresses.value.length >= addressService.maxAddresses)

const localErrors = computed<Record<Field, string>>(() => ({
  label: form.label.trim() === '' ? 'Label wajib diisi, contoh: Rumah.' : form.label.length > 40 ? 'Label maksimal 40 karakter.' : '',
  recipientName: form.recipientName.trim().length < 2 ? 'Nama penerima minimal 2 karakter.' : '',
  phone: isValidPhone(form.phone) ? '' : 'Format nomor HP tidak valid, contoh 081234567890.',
  address: form.address.trim().length < 10 ? 'Alamat minimal 10 karakter.' : '',
  notes: form.notes.length > 500 ? 'Catatan maksimal 500 karakter.' : '',
}))
const isValid = computed(() => Object.values(localErrors.value).every((m) => m === ''))
const errorFor = (field: Field): string =>
  (touched[field] ? localErrors.value[field] : '') || fieldErrors.value[field]?.[0] || ''
const inputClass = (field: Field): string => `field${errorFor(field) ? ' field-invalid' : ''}`

async function load(): Promise<void> {
  loading.value = true
  loadError.value = null
  try {
    addresses.value = await addressService.list()
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.message : 'Gagal memuat alamat.'
  } finally {
    loading.value = false
  }
}

onMounted(load)

function resetForm(): void {
  form.label = ''
  form.recipientName = ''
  form.phone = ''
  form.address = ''
  form.notes = ''
  areaQuery.value = ''
  areas.value = []
  selectedArea.value = null
  editingId.value = null
  makeDefault.value = false
  formError.value = null
  fieldErrors.value = {}
  ;(Object.keys(touched) as Field[]).forEach((f) => (touched[f] = false))
}

function openCreate(): void {
  resetForm()
  formOpen.value = true
}

function openEdit(address: Address): void {
  resetForm()
  editingId.value = address.id
  form.label = address.label
  form.recipientName = address.recipientName
  form.phone = address.phone
  form.address = address.address
  form.notes = address.notes ?? ''
  selectedArea.value = { id: address.areaId, name: address.areaId, city: null, province: null, postalCode: null }
  areaQuery.value = address.areaId
  makeDefault.value = address.isDefault
  formOpen.value = true
}

function closeForm(): void {
  formOpen.value = false
  resetForm()
}

/* pencarian area */
function onAreaInput(value: string): void {
  areaQuery.value = value
  selectedArea.value = null
  areas.value = []
  areasError.value = null
  clearTimeout(areaTimer)
  if (value.trim().length < 2) return

  areaTimer = setTimeout(async () => {
    areasLoading.value = true
    try {
      areas.value = await deliveryService.searchAreas(value)
      if (areas.value.length === 0) areasError.value = 'Area tidak ditemukan.'
    } catch (e) {
      areasError.value = e instanceof Error ? e.message : 'Gagal mencari area.'
    } finally {
      areasLoading.value = false
    }
  }, 400)
}

function pickArea(area: Area): void {
  selectedArea.value = area
  areaQuery.value = [area.name, area.city].filter(Boolean).join(', ')
  areas.value = []
}

function buildPayload(): AddressPayload {
  return {
    label: form.label.trim(),
    recipient_name: form.recipientName.trim(),
    phone: normalizePhone(form.phone),
    address: form.address.trim(),
    area_id: selectedArea.value!.id,
    notes: form.notes.trim(),
    ...(makeDefault.value ? { is_default: true } : {}),
  }
}

async function save(): Promise<void> {
  ;(Object.keys(touched) as Field[]).forEach((f) => (touched[f] = true))
  formError.value = null
  fieldErrors.value = {}

  if (!isValid.value) {
    const first = (Object.keys(localErrors.value) as Field[]).find((f) => localErrors.value[f])
    if (first) document.getElementById(`addr-${first}`)?.focus()
    return
  }
  if (!selectedArea.value) {
    formError.value = 'Pilih area pengiriman terlebih dahulu.'
    return
  }

  saving.value = true
  try {
    if (editingId.value) {
      await addressService.update(editingId.value, buildPayload())
    } else {
      await addressService.create(buildPayload())
    }
    await load()
    closeForm()
  } catch (e) {
    if (e instanceof ApiError) {
      fieldErrors.value = e.errors ?? {}
      formError.value = e.message
    } else {
      formError.value = 'Gagal menyimpan alamat.'
    }
  } finally {
    saving.value = false
  }
}

async function remove(address: Address): Promise<void> {
  if (!confirm(`Hapus alamat "${address.label}"?`)) return
  try {
    await addressService.remove(address.id)
    await load()
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.message : 'Gagal menghapus alamat.'
  }
}

async function setDefault(address: Address): Promise<void> {
  try {
    await addressService.update(address.id, { is_default: true })
    await load()
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.message : 'Gagal mengubah alamat default.'
  }
}
</script>

<template>
  <section class="container-page max-w-3xl py-10">
    <PageHeader
      align="left"
      eyebrow="Akun"
      title="Alamat tersimpan"
      subtitle="Simpan alamat pengantaran supaya checkout berikutnya lebih cepat."
    >
      <template #actions>
        <button
          v-if="!formOpen"
          class="btn-primary"
          :disabled="atLimit"
          @click="openCreate"
        >
          Tambah alamat
        </button>
      </template>
    </PageHeader>

    <p v-if="atLimit" class="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-xs text-amber-800">
      Maksimal {{ addressService.maxAddresses }} alamat tersimpan. Hapus salah satu untuk menambah yang baru.
    </p>

    <!-- Form -->
    <form v-if="formOpen" class="card mb-6 grid gap-4 p-6" novalidate @submit.prevent="save">
      <h2 class="text-base font-bold text-emerald-950">
        {{ editingId ? 'Ubah alamat' : 'Alamat baru' }}
      </h2>

      <div class="grid gap-4 sm:grid-cols-2">
        <div class="grid gap-1.5">
          <label for="addr-label" class="text-sm font-semibold">Label</label>
          <input id="addr-label" v-model="form.label" type="text" placeholder="Rumah / Kantor" :class="inputClass('label')" :aria-invalid="!!errorFor('label')" @blur="touched.label = true" />
          <p class="min-h-4 text-xs text-red-600" role="alert">{{ errorFor('label') }}</p>
        </div>

        <div class="grid gap-1.5">
          <label for="addr-recipientName" class="text-sm font-semibold">Nama penerima</label>
          <input id="addr-recipientName" v-model="form.recipientName" type="text" autocomplete="name" :class="inputClass('recipientName')" :aria-invalid="!!errorFor('recipientName')" @blur="touched.recipientName = true" />
          <p class="min-h-4 text-xs text-red-600" role="alert">{{ errorFor('recipientName') }}</p>
        </div>
      </div>

      <div class="grid gap-1.5">
        <label for="addr-phone" class="text-sm font-semibold">Nomor HP</label>
        <input id="addr-phone" v-model="form.phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="081234567890" :class="inputClass('phone')" :aria-invalid="!!errorFor('phone')" @blur="touched.phone = true" />
        <p class="min-h-4 text-xs text-red-600" role="alert">{{ errorFor('phone') }}</p>
      </div>

      <div class="grid gap-1.5">
        <label for="addr-area" class="text-sm font-semibold">Cari area</label>
        <input
          id="addr-area"
          :value="areaQuery"
          type="search"
          placeholder="Contoh: Kemang"
          class="field"
          @input="onAreaInput(($event.target as HTMLInputElement).value)"
        />
        <p v-if="areasLoading" class="text-xs text-neutral-500">Mencari area…</p>
        <p v-else-if="areasError" class="text-xs text-red-600" role="alert">{{ areasError }}</p>
        <p v-else-if="selectedArea" class="text-xs font-medium text-emerald-700">
          Area: {{ selectedArea.id }}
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

      <div class="grid gap-1.5">
        <label for="addr-address" class="text-sm font-semibold">Alamat lengkap</label>
        <textarea id="addr-address" v-model="form.address" rows="3" autocomplete="street-address" :class="inputClass('address')" :aria-invalid="!!errorFor('address')" @blur="touched.address = true" />
        <p class="min-h-4 text-xs text-red-600" role="alert">{{ errorFor('address') }}</p>
      </div>

      <div class="grid gap-1.5">
        <label for="addr-notes" class="text-sm font-semibold">Catatan <span class="font-normal text-neutral-400">(opsional)</span></label>
        <input id="addr-notes" v-model="form.notes" type="text" placeholder="Pagar hitam, titip ke satpam" :class="inputClass('notes')" @blur="touched.notes = true" />
        <p class="min-h-4 text-xs text-red-600" role="alert">{{ errorFor('notes') }}</p>
      </div>

      <label class="flex items-center gap-2 text-sm font-medium">
        <input v-model="makeDefault" type="checkbox" class="h-4 w-4 accent-emerald-700" />
        Jadikan alamat default
      </label>

      <p v-if="formError" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ formError }}</p>

      <div class="flex flex-wrap gap-2">
        <button class="btn-primary" :disabled="saving" type="submit">
          <span v-if="saving" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" aria-hidden="true" />
          {{ saving ? 'Menyimpan…' : 'Simpan alamat' }}
        </button>
        <button type="button" class="btn-ghost" @click="closeForm">Batal</button>
      </div>
    </form>

    <div v-if="loading" class="grid gap-3" aria-busy="true">
      <div v-for="n in 2" :key="n" class="h-28 animate-pulse rounded-card bg-neutral-200/60" />
    </div>

    <EmptyState
      v-else-if="loadError"
      emoji="😕"
      title="Gagal memuat alamat"
      :description="loadError"
    >
      <button class="btn-primary" @click="load">Coba lagi</button>
    </EmptyState>

    <EmptyState
      v-else-if="addresses.length === 0 && !formOpen"
      emoji="📍"
      title="Belum ada alamat tersimpan"
      description="Simpan alamat rumah atau kantor supaya tidak perlu mengetik ulang saat checkout."
    >
      <button class="btn-primary" @click="openCreate">Tambah alamat</button>
    </EmptyState>

    <ul v-else class="grid gap-3">
      <li
        v-for="address in addresses"
        :key="address.id"
        class="card p-5 transition duration-300 hover:shadow-lift"
        :class="address.isDefault ? 'ring-2 ring-emerald-600/40' : ''"
      >
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0">
            <p class="flex items-center gap-2 text-sm font-extrabold text-emerald-950">
              {{ address.label }}
              <span v-if="address.isDefault" class="rounded-full bg-emerald-800 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">
                Default
              </span>
            </p>
            <p class="mt-1.5 text-sm font-semibold text-neutral-800">{{ address.recipientName }}</p>
            <p class="text-xs text-neutral-500">{{ address.phone }}</p>
            <p class="mt-1.5 text-xs leading-relaxed text-neutral-600">{{ address.address }}</p>
            <p v-if="address.notes" class="mt-1 text-xs italic text-neutral-500">“{{ address.notes }}”</p>
          </div>

          <div class="flex shrink-0 flex-wrap gap-1">
            <button v-if="!address.isDefault" class="btn-ghost text-xs" @click="setDefault(address)">Jadikan default</button>
            <button class="btn-ghost text-xs" @click="openEdit(address)">Ubah</button>
            <button class="rounded-full px-3 py-2 text-xs font-semibold text-tomato transition hover:bg-orange-50" @click="remove(address)">Hapus</button>
          </div>
        </div>
      </li>
    </ul>
  </section>
</template>
