<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useBranchStore } from '@/stores/branch'
import { useCartStore } from '@/stores/cart'
import type { Branch } from '@/types/branch'

/**
 * Satu-satunya tempat memilih "Ambil sendiri / Diantar" dan cabang.
 * Dipakai di bawah header (beranda & menu) dan di halaman checkout.
 */
const props = defineProps<{ compact?: boolean }>()
const branch = useBranchStore()
const cart = useCartStore()

const root = ref<HTMLElement | null>(null)
const open = ref(false)
const editing = ref(false)
const collapsed = computed(() => props.compact && branch.selected && !branch.error && !editing.value)

function toggleEditing(): void {
  editing.value = !editing.value
  open.value = false
  pending.value = null
}
const pending = ref<Branch | null>(null)

function closeOnOutsideClick(event: MouseEvent): void {
  if (open.value && root.value && !root.value.contains(event.target as Node)) {
    open.value = false
    pending.value = null
  }
}

onMounted(() => {
  void branch.load()
  document.addEventListener('click', closeOnOutsideClick)
})

onBeforeUnmount(() => document.removeEventListener('click', closeOnOutsideClick))

const hours = computed(() =>
  branch.selected ? `${branch.selected.opensAt}–${branch.selected.closesAt}` : '',
)

function toggle(): void {
  open.value = !open.value
  pending.value = null
}

function choose(target: Branch): void {
  if (target.id === branch.selectedId) {
    open.value = false
    return
  }
  // Menu dan harga bisa beda antar cabang, jadi keranjang lama tidak dibawa pindah.
  if (cart.totalQuantity > 0) {
    pending.value = target
    return
  }
  branch.select(target.id)
  open.value = false
}

function confirmSwitch(): void {
  if (!pending.value) return
  cart.clearCart()
  branch.select(pending.value.id)
  pending.value = null
  open.value = false
}

const modeClass = (active: boolean): string =>
  active ? 'bg-emerald-800 text-white shadow-soft' : 'text-neutral-600 hover:text-emerald-800'
</script>

<template>
  <div ref="root" @keydown.esc="open = false">
    <div v-if="props.compact && branch.selected && !branch.error" class="flex items-center justify-between gap-3">
      <p class="text-sm text-emerald-950">
        <strong>{{ branch.fulfillment === 'delivery' ? 'Diantar dari' : 'Ambil di' }} {{ branch.selected.name }}</strong>
      </p>
      <button type="button" class="min-h-11 shrink-0 text-sm font-bold text-emerald-700 underline underline-offset-2" :aria-expanded="editing" @click="toggleEditing">
        {{ editing ? 'Tutup pilihan' : 'Ubah' }}
      </button>
    </div>

    <div v-if="!collapsed" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
      <div
        class="inline-flex rounded-full bg-white p-0.5 ring-1 ring-neutral-200"
        role="radiogroup"
        aria-label="Cara pengambilan"
      >
        <button
          type="button"
          role="radio"
          :aria-checked="branch.fulfillment === 'pickup'"
          class="rounded-full px-4 py-1.5 text-xs font-bold transition"
          :class="modeClass(branch.fulfillment === 'pickup')"
          @click="branch.setFulfillment('pickup')"
        >
          Ambil sendiri
        </button>
        <button
          type="button"
          role="radio"
          :aria-checked="branch.fulfillment === 'delivery'"
          :disabled="!branch.deliveryAvailable"
          :title="branch.deliveryAvailable ? undefined : 'Cabang ini belum melayani pengiriman'"
          class="rounded-full px-4 py-1.5 text-xs font-bold transition disabled:cursor-not-allowed disabled:opacity-40"
          :class="modeClass(branch.fulfillment === 'delivery')"
          @click="branch.setFulfillment('delivery')"
        >
          Diantar
        </button>
      </div>

      <p v-if="branch.loading && !branch.loaded" class="h-5 w-32 animate-pulse rounded-full bg-neutral-200/70" aria-busy="true" />

      <button
        v-else-if="branch.error"
        type="button"
        class="text-xs font-bold text-tomato underline underline-offset-2"
        @click="branch.load(true)"
      >
        Cabang gagal dimuat · Coba lagi
      </button>

      <button
        v-else
        type="button"
        class="flex min-w-0 items-center gap-1.5 rounded-full px-2 py-1 text-xs font-semibold text-emerald-950 transition hover:bg-emerald-50"
        :aria-expanded="open"
        aria-haspopup="listbox"
        @click="toggle"
      >
        <span aria-hidden="true">📍</span>
        <span class="truncate">{{ branch.selected?.name ?? 'Pilih cabang' }}</span>
        <span
          v-if="branch.selected"
          class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-bold"
          :class="branch.selected.isOpen ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'"
        >
          {{ branch.selected.isOpen ? 'Buka' : 'Tutup' }}
        </span>
        <svg
          class="h-3.5 w-3.5 shrink-0 text-neutral-400 transition"
          :class="open ? 'rotate-180' : ''"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2.5"
          stroke-linecap="round"
          stroke-linejoin="round"
          aria-hidden="true"
        >
          <path d="M6 9l6 6 6-6" />
        </svg>
      </button>
    </div>

    <p
      v-if="branch.selected && !branch.selected.isOpen"
      class="mt-2 rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-900"
      role="status"
    >
      <template v-if="branch.selected.isClosedAllDay">Cabang tutup hari ini.</template>
      <template v-else>Cabang sedang tutup. Jam operasional {{ hours }} WIB.</template>
      Pesanan baru belum bisa dibuat.
    </p>

    <div v-if="open" class="mt-2 rounded-2xl bg-white p-1 shadow-soft ring-1 ring-neutral-200">
      <p v-if="branch.branches.length === 0" class="px-3 py-3 text-xs text-neutral-500">Belum ada cabang aktif.</p>

      <ul v-else role="listbox" aria-label="Pilih cabang" class="grid gap-0.5">
        <li v-for="item in branch.branches" :key="item.id">
          <button
            type="button"
            role="option"
            :aria-selected="item.id === branch.selectedId"
            class="flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-left transition hover:bg-emerald-50"
            :class="item.id === branch.selectedId ? 'bg-emerald-50' : ''"
            @click="choose(item)"
          >
            <span class="min-w-0">
              <span class="block truncate text-sm font-bold text-emerald-950">{{ item.name }}</span>
              <span class="block text-[11px] text-neutral-500">{{ item.opensAt }}–{{ item.closesAt }} WIB</span>
            </span>
            <span
              class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold"
              :class="item.isOpen ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'"
            >
              {{ item.isOpen ? 'Buka' : 'Tutup' }}
            </span>
          </button>
        </li>
      </ul>

      <div v-if="pending" class="m-1 rounded-xl bg-amber-50 p-3" role="alert">
        <p class="text-xs leading-relaxed text-amber-900">
          Pindah ke <strong>{{ pending.name }}</strong>? Keranjang akan dikosongkan karena menu dan harga bisa berbeda.
        </p>
        <div class="mt-2 flex gap-2">
          <button type="button" class="btn-primary px-4 py-2 text-xs" @click="confirmSwitch">Ya, pindah cabang</button>
          <button type="button" class="btn-ghost px-3 py-2 text-xs" @click="pending = null">Batal</button>
        </div>
      </div>
    </div>
  </div>
</template>
