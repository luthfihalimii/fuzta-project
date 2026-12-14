<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ApiError } from '@/api/client'
import AuthShell from '@/components/auth/AuthShell.vue'
import { useAuthStore } from '@/stores/auth'
import { isValidPhone, normalizePhone } from '@/utils/phone'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

type Field = 'name' | 'email' | 'phone' | 'password' | 'confirm'

const form = reactive<Record<Field, string>>({ name: '', email: '', phone: '', password: '', confirm: '' })
const touched = reactive<Record<Field, boolean>>({ name: false, email: false, phone: false, password: false, confirm: false })
const loading = ref(false)
const submitError = ref<string | null>(null)
const fieldErrors = ref<Record<string, string[]>>({})
const showPassword = ref(false)

// sama dengan backend: password minimal 8 karakter
const MIN_PASSWORD = 8

const localErrors = computed<Record<Field, string>>(() => ({
  name: form.name.trim().length < 2 ? 'Nama minimal 2 karakter.' : '',
  email: /^[^\s@]+@[^\s@]+$/.test(form.email.trim()) ? '' : 'Masukkan alamat email yang valid.',
  phone: isValidPhone(form.phone) ? '' : 'Format nomor HP tidak valid, contoh 081234567890.',
  password: form.password.length < MIN_PASSWORD ? `Kata sandi minimal ${MIN_PASSWORD} karakter.` : '',
  confirm: form.confirm !== form.password ? 'Konfirmasi kata sandi belum sama.' : '',
}))

/** Kekuatan kata sandi sederhana untuk umpan balik visual. */
const strength = computed(() => {
  const value = form.password
  if (value.length === 0) return 0
  let score = 0
  if (value.length >= MIN_PASSWORD) score += 1
  if (/[A-Z]/.test(value) || /[^a-zA-Z0-9]/.test(value)) score += 1
  if (value.length >= 12) score += 1
  return score
})

const isValid = computed(() => Object.values(localErrors.value).every((message) => message === ''))

const errorFor = (field: Field): string =>
  (touched[field] ? localErrors.value[field] : '') || fieldErrors.value[field]?.[0] || ''

const inputClass = (field: Field): string => `field${errorFor(field) ? ' field-invalid' : ''}`

function safeRedirect(value: unknown): string {
  return typeof value === 'string' && value.startsWith('/') && !value.startsWith('//') ? value : '/'
}

async function submit(): Promise<void> {
  if (loading.value) return
  ;(Object.keys(touched) as Field[]).forEach((field) => (touched[field] = true))
  submitError.value = null
  fieldErrors.value = {}

  if (!isValid.value) {
    const firstInvalid = (Object.keys(localErrors.value) as Field[]).find((field) => localErrors.value[field])
    if (firstInvalid) document.getElementById(firstInvalid)?.focus()
    return
  }

  loading.value = true
  try {
    await auth.register({ name: form.name, email: form.email, phone: normalizePhone(form.phone), password: form.password })
    await router.push(safeRedirect(route.query.redirect))
  } catch (e) {
    if (e instanceof ApiError) {
      fieldErrors.value = e.errors ?? {}
      submitError.value = e.message
    } else {
      submitError.value = e instanceof Error ? e.message : 'Gagal mendaftar.'
    }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <AuthShell title="Daftar akun" subtitle="Gunakan nomor HP untuk masuk dan email untuk pemulihan akun.">
    <form class="grid gap-4" @submit.prevent="submit" novalidate>
      <div class="grid gap-1.5">
        <label for="name" class="text-sm font-semibold">Nama lengkap</label>
        <input id="name" v-model="form.name" type="text" autocomplete="name" placeholder="Budi Santoso" :class="inputClass('name')" :aria-invalid="!!errorFor('name')" aria-describedby="name-error" @blur="touched.name = true" />
        <p id="name-error" class="min-h-4 text-xs text-red-600" role="alert">{{ errorFor('name') }}</p>
      </div>

      <div class="grid gap-1.5">
        <label for="email" class="text-sm font-semibold">Email</label>
        <input id="email" v-model.trim="form.email" type="email" autocomplete="email" required maxlength="255" :class="inputClass('email')" :aria-invalid="!!errorFor('email')" aria-describedby="email-error" @blur="touched.email = true" @input="delete fieldErrors.email" />
        <p id="email-error" class="min-h-4 text-xs text-red-600" role="alert">{{ errorFor('email') }}</p>
      </div>

      <div class="grid gap-1.5">
        <label for="phone" class="text-sm font-semibold">Nomor HP</label>
        <input id="phone" v-model="form.phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="081234567890" :class="inputClass('phone')" :aria-invalid="!!errorFor('phone')" aria-describedby="phone-error" @blur="touched.phone = true" />
        <p id="phone-error" class="min-h-4 text-xs text-red-600" role="alert">{{ errorFor('phone') }}</p>
      </div>

      <div class="grid gap-1.5">
        <label for="password" class="text-sm font-semibold">Kata sandi</label>
        <div class="relative">
          <input
            id="password"
            v-model="form.password"
            :type="showPassword ? 'text' : 'password'"
            autocomplete="new-password"
            placeholder="Minimal 8 karakter"
            :class="inputClass('password')"
            :aria-invalid="!!errorFor('password')"
            aria-describedby="password-error password-strength"
            @blur="touched.password = true"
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

        <!-- Indikator kekuatan -->
        <div v-if="form.password" id="password-strength" class="flex items-center gap-2" aria-live="polite">
          <span class="h-1.5 flex-1 overflow-hidden rounded-full bg-neutral-200">
            <span
              class="block h-full rounded-full transition-all duration-300"
              :class="strength <= 1 ? 'bg-red-400' : strength === 2 ? 'bg-amber-400' : 'bg-emerald-500'"
              :style="{ width: `${(strength / 3) * 100}%` }"
            />
          </span>
          <span class="text-[11px] font-semibold text-neutral-500">
            {{ strength <= 1 ? 'Lemah' : strength === 2 ? 'Cukup' : 'Kuat' }}
          </span>
        </div>

        <p id="password-error" class="min-h-4 text-xs text-red-600" role="alert">{{ errorFor('password') }}</p>
      </div>

      <div class="grid gap-1.5">
        <label for="confirm" class="text-sm font-semibold">Ulangi kata sandi</label>
        <input id="confirm" v-model="form.confirm" type="password" autocomplete="new-password" placeholder="Ketik ulang" :class="inputClass('confirm')" :aria-invalid="!!errorFor('confirm')" aria-describedby="confirm-error" @blur="touched.confirm = true" />
        <p id="confirm-error" class="min-h-4 text-xs text-red-600" role="alert">{{ errorFor('confirm') }}</p>
      </div>

      <p v-if="submitError" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">
        {{ submitError }}
      </p>

      <button class="btn-primary w-full" :disabled="loading">
        <span v-if="loading" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" aria-hidden="true" />
        {{ loading ? 'Mendaftarkan…' : 'Daftar' }}
      </button>

      <p class="text-center text-xs text-neutral-500">
        Sudah punya akun?
        <RouterLink :to="{ name: 'login', query: route.query }" class="font-bold text-emerald-700 underline underline-offset-2 hover:text-emerald-800">
          Masuk
        </RouterLink>
      </p>
    </form>
  </AuthShell>
</template>
