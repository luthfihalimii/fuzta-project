<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ApiError } from '@/api/client'
import PageHeader from '@/components/common/PageHeader.vue'
import { useAuthStore } from '@/stores/auth'
import { formatPhone } from '@/utils/phone'

const auth = useAuthStore()
const router = useRouter()

const name = ref(auth.user?.name ?? '')
const loading = ref(false)
const saving = ref(false)
const loadError = ref<string | null>(null)
const saveError = ref<string | null>(null)
const saved = ref(false)

const nameError = computed(() => (name.value.trim().length < 2 ? 'Nama minimal 2 karakter.' : ''))
const dirty = computed(() => name.value.trim() !== (auth.user?.name ?? ''))

onMounted(async () => {
  loading.value = true
  try {
    await auth.refresh()
    name.value = auth.user?.name ?? ''
  } catch (e) {
    // Jangan tendang user keluar hanya karena gagal memuat profil.
    loadError.value = e instanceof ApiError ? e.message : 'Gagal memuat profil.'
  } finally {
    loading.value = false
  }
})

async function save(): Promise<void> {
  if (saving.value || nameError.value || !dirty.value) return
  saving.value = true
  saveError.value = null
  saved.value = false
  try {
    await auth.updateName(name.value.trim())
    saved.value = true
  } catch (e) {
    if (e instanceof ApiError) {
      saveError.value = e.errors?.name?.[0] ?? e.message
    } else {
      saveError.value = 'Gagal menyimpan. Coba lagi.'
    }
  } finally {
    saving.value = false
  }
}

async function handleLogout(): Promise<void> {
  auth.logout()
  await router.push({ name: 'home' })
}
</script>

<template>
  <section class="container-page max-w-2xl py-10">
    <PageHeader
      align="left"
      eyebrow="Akun"
      title="Profil saya"
      subtitle="Perbarui nama tampilan. Nomor HP dipakai untuk masuk dan tidak bisa diubah."
    />

    <div v-if="loading" class="card h-52 animate-pulse" aria-busy="true" />

    <template v-else>
      <!-- Kartu identitas -->
      <div class="card mb-4 flex items-center gap-4 p-5">
        <span class="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-emerald-800 text-xl font-extrabold text-white" aria-hidden="true">
          {{ auth.user?.name?.charAt(0).toUpperCase() ?? '?' }}
        </span>
        <div class="min-w-0">
          <p class="truncate text-base font-extrabold text-emerald-950">{{ auth.user?.name }}</p>
          <p class="truncate text-sm text-neutral-500">{{ auth.user ? formatPhone(auth.user.phone) : '—' }}</p>
        </div>
      </div>

      <div class="card grid gap-5 p-6">
        <div class="grid gap-1.5">
          <label for="name" class="text-sm font-semibold">Nama</label>
          <input
            id="name"
            v-model="name"
            type="text"
            autocomplete="name"
            class="field"
            :class="nameError ? 'field-invalid' : ''"
            :aria-invalid="!!nameError"
          />
          <p class="min-h-4 text-xs text-red-600" role="alert">{{ nameError }}</p>
        </div>

        <div class="grid gap-1.5">
          <span class="text-sm font-semibold">Nomor HP</span>
          <p class="rounded-xl bg-cream px-4 py-3 text-sm font-medium text-neutral-700 ring-1 ring-neutral-200">
            {{ auth.user ? formatPhone(auth.user.phone) : '—' }}
          </p>
          <p class="text-xs text-neutral-500">Nomor HP tidak dapat diubah melalui aplikasi.</p>
        </div>

        <p v-if="loadError" class="rounded-xl bg-amber-50 px-3 py-2.5 text-xs text-amber-800">{{ loadError }}</p>
        <p v-if="saveError" class="rounded-xl bg-red-50 px-3 py-2.5 text-sm text-red-700" role="alert">{{ saveError }}</p>
        <p v-if="saved" class="rounded-xl bg-emerald-50 px-3 py-2.5 text-sm font-medium text-emerald-800" role="status">Nama berhasil diperbarui.</p>

        <div class="flex flex-wrap items-center gap-2">
          <button class="btn-primary" :disabled="saving || !dirty || !!nameError" @click="save">
            <span v-if="saving" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" aria-hidden="true" />
            {{ saving ? 'Menyimpan…' : 'Simpan perubahan' }}
          </button>
          <button class="btn-ghost" @click="handleLogout">Keluar</button>
        </div>
      </div>

      <!-- Tautan cepat -->
      <div class="mt-4 grid gap-3 sm:grid-cols-2">
        <RouterLink :to="{ name: 'orders' }" class="card group flex items-center justify-between gap-3 p-5 transition hover:shadow-lift">
          <span class="flex items-center gap-3">
            <span class="grid h-10 w-10 place-items-center rounded-full bg-amber-100 text-lg" aria-hidden="true">🧾</span>
            <span>
              <span class="block text-sm font-bold text-emerald-950">Riwayat pesanan</span>
              <span class="block text-xs text-neutral-500">Lihat pesanan sebelumnya</span>
            </span>
          </span>
          <svg class="h-4 w-4 shrink-0 text-neutral-400 transition group-hover:translate-x-1 group-hover:text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M5 12h14M13 6l6 6-6 6" />
          </svg>
        </RouterLink>

        <RouterLink :to="{ name: 'addresses' }" class="card group flex items-center justify-between gap-3 p-5 transition hover:shadow-lift">
          <span class="flex items-center gap-3">
            <span class="grid h-10 w-10 place-items-center rounded-full bg-emerald-100 text-lg" aria-hidden="true">📍</span>
            <span>
              <span class="block text-sm font-bold text-emerald-950">Alamat tersimpan</span>
              <span class="block text-xs text-neutral-500">Percepat checkout</span>
            </span>
          </span>
          <svg class="h-4 w-4 shrink-0 text-neutral-400 transition group-hover:translate-x-1 group-hover:text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M5 12h14M13 6l6 6-6 6" />
          </svg>
        </RouterLink>
      </div>
    </template>
  </section>
</template>
