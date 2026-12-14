<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ApiError } from '@/api/client'
import AuthShell from '@/components/auth/AuthShell.vue'
import { useAuthStore } from '@/stores/auth'
import { useMock } from '@/config/env'
import { isValidPhone } from '@/utils/phone'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const phone = ref('')
const password = ref('')
const showPassword = ref(false)
const loading = ref(false)
const submitError = ref<string | null>(null)
const fieldErrors = ref<Record<string, string[]>>({})

// hanya terima path internal, tolak URL luar (cegah open redirect)
function safeRedirect(value: unknown): string {
  return typeof value === 'string' && value.startsWith('/') && !value.startsWith('//') ? value : '/'
}

const phoneError = computed(() =>
  phone.value === '' || isValidPhone(phone.value) ? '' : 'Format nomor HP tidak valid, contoh 081234567890.',
)

async function submit(): Promise<void> {
  if (loading.value) return
  submitError.value = null
  fieldErrors.value = {}

  if (!isValidPhone(phone.value)) {
    fieldErrors.value = { phone: ['Format nomor HP tidak valid (contoh: 081234567890).'] }
    return
  }

  loading.value = true
  try {
    await auth.login(phone.value, password.value)
    await router.push(safeRedirect(route.query.redirect))
  } catch (e) {
    if (e instanceof ApiError) {
      fieldErrors.value = e.errors ?? {}
      submitError.value = e.message
    } else {
      submitError.value = e instanceof Error ? e.message : 'Gagal masuk.'
    }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <AuthShell title="Masuk" subtitle="Gunakan nomor HP yang terdaftar.">
    <p v-if="route.query.reset === '1'" class="mb-4 rounded-xl bg-emerald-50 px-3 py-2 text-sm text-emerald-800" role="status">
      Kata sandi berhasil diubah. Silakan masuk kembali.
    </p>
    <form class="grid gap-4" @submit.prevent="submit" novalidate>
      <div class="grid gap-1.5">
        <label for="phone" class="text-sm font-semibold">Nomor HP</label>
        <input
          id="phone"
          v-model="phone"
          type="tel"
          inputmode="tel"
          autocomplete="tel"
          required
          placeholder="081234567890"
          class="field"
          :class="(phoneError || fieldErrors.phone) ? 'field-invalid' : ''"
          :aria-invalid="!!(phoneError || fieldErrors.phone)"
          aria-describedby="phone-error"
        />
        <p id="phone-error" class="min-h-4 text-xs text-red-600" role="alert">
          {{ phoneError || fieldErrors.phone?.[0] || '' }}
        </p>
      </div>

      <div class="grid gap-1.5">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
          <label for="password" class="text-sm font-semibold">Kata sandi</label>
          <RouterLink v-if="!useMock" :to="{ name: 'reset-password', query: { redirect: route.query.redirect } }" class="text-sm font-semibold text-emerald-700 underline underline-offset-2">
            Lupa kata sandi?
          </RouterLink>
        </div>
        <div class="relative">
          <input
            id="password"
            v-model="password"
            :type="showPassword ? 'text' : 'password'"
            required
            autocomplete="current-password"
            placeholder="••••••••"
            class="field pr-12"
            :class="fieldErrors.password ? 'field-invalid' : ''"
            :aria-invalid="!!fieldErrors.password"
            aria-describedby="password-error"
          />
          <button
            type="button"
            class="absolute right-2 top-1/2 grid h-8 w-8 -translate-y-1/2 place-items-center rounded-full text-neutral-400 transition hover:bg-neutral-100 hover:text-neutral-600"
            :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
            @click="showPassword = !showPassword"
          >
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path v-if="!showPassword" d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z" />
              <circle v-if="!showPassword" cx="12" cy="12" r="2.5" />
              <path v-else d="M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8M9.4 5.4A9.5 9.5 0 0112 5c6.5 0 10 7 10 7a17 17 0 01-3.2 4.1M6.4 6.6A17 17 0 002 12s3.5 7 10 7a9.6 9.6 0 004.1-.9" />
            </svg>
          </button>
        </div>
        <p id="password-error" class="min-h-4 text-xs text-red-600" role="alert">{{ fieldErrors.password?.[0] || '' }}</p>
      </div>

      <p v-if="useMock" class="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800">
        Mode demo: isi nomor HP apa saja dan kata sandi minimal 6 karakter.
      </p>

      <p v-if="submitError" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">
        {{ submitError }}
      </p>

      <button class="btn-primary w-full" :disabled="loading">
        <span v-if="loading" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" aria-hidden="true" />
        {{ loading ? 'Memproses…' : 'Masuk' }}
      </button>

      <p class="text-center text-xs text-neutral-500">
        Belum punya akun?
        <RouterLink :to="{ name: 'register', query: route.query }" class="font-bold text-emerald-700 underline underline-offset-2 hover:text-emerald-800">
          Daftar sekarang
        </RouterLink>
      </p>
    </form>

    <RouterLink :to="{ name: 'menu' }" class="mt-4 block text-center text-xs font-semibold text-neutral-500 underline underline-offset-2 hover:text-emerald-800">
      Lanjut tanpa masuk
    </RouterLink>
  </AuthShell>
</template>
