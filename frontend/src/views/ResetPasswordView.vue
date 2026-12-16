<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ApiError } from '@/api/client'
import AuthShell from '@/components/auth/AuthShell.vue'
import { authService } from '@/services/authService'
import { useBranchStore } from '@/stores/branch'

const route = useRoute()
const router = useRouter()
const branch = useBranchStore()
const email = ref('')
const code = ref('')
const password = ref('')
const confirmation = ref('')
const codeInput = ref<HTMLInputElement | null>(null)
const emailInput = ref<HTMLInputElement | null>(null)
const status = ref('')
const error = ref('')
const fieldErrors = ref<Record<string, string[]>>({})
const pending = ref(false)
const contacts = computed(() => branch.branches.flatMap(({ name, phone, id }) => {
  const number = phone?.replace(/[^\d+]/g, '') ?? ''
  return /^\+?\d{8,16}$/.test(number) ? [{ id, name, phone, number }] : []
}))

onMounted(() => void branch.load())

function showError(cause: unknown): void {
  if (cause instanceof ApiError) {
    fieldErrors.value = cause.errors ?? {}
    if (cause.status === 429) {
      error.value = 'Terlalu banyak percobaan. Tunggu sebentar sebelum mencoba lagi.'
      return
    }
    if (Object.keys(fieldErrors.value).length > 0) return
  }
  error.value = 'Permintaan gagal. Coba lagi.'
}

async function sendCode(): Promise<void> {
  if (pending.value) return
  error.value = ''
  fieldErrors.value = {}
  if (!email.value) {
    fieldErrors.value = { email: ['Masukkan email yang terdaftar.'] }
    emailInput.value?.focus()
    return
  }
  pending.value = true
  try {
    const response = await authService.requestPasswordReset(email.value)
    status.value = response.message
    code.value = ''
    await nextTick()
    codeInput.value?.focus()
  } catch (cause) {
    showError(cause)
  } finally {
    pending.value = false
  }
}

async function changeEmail(): Promise<void> {
  status.value = ''
  error.value = ''
  fieldErrors.value = {}
  code.value = ''
  password.value = ''
  confirmation.value = ''
  await nextTick()
  emailInput.value?.focus()
}

async function resetPassword(): Promise<void> {
  if (pending.value) return
  error.value = ''
  fieldErrors.value = {}
  if (password.value !== confirmation.value) {
    fieldErrors.value = { password_confirmation: ['Kedua kata sandi harus sama.'] }
    return
  }
  pending.value = true
  try {
    await authService.resetPassword(email.value, code.value, password.value, confirmation.value)
    await router.replace({ name: 'login', query: { redirect: route.query.redirect, reset: '1' } })
  } catch (cause) {
    showError(cause)
  } finally {
    pending.value = false
  }
}
</script>

<template>
  <AuthShell title="Atur ulang kata sandi" subtitle="Gunakan email yang terdaftar pada akunmu.">
    <form v-if="!status" class="grid gap-4" novalidate @submit.prevent="sendCode">
      <div class="grid gap-1.5">
        <label for="reset-email" class="text-sm font-semibold">Email</label>
        <input id="reset-email" ref="emailInput" v-model.trim="email" type="email" autocomplete="email" required maxlength="255" class="field" :aria-invalid="!!fieldErrors.email" aria-describedby="reset-email-error" />
        <p v-if="fieldErrors.email" id="reset-email-error" class="text-sm text-red-700" role="alert">{{ fieldErrors.email[0] }}</p>
      </div>
      <button type="submit" class="btn-primary" :disabled="pending">{{ pending ? 'Mengirim…' : 'Kirim kode' }}</button>
    </form>

    <form v-else class="grid gap-4" @submit.prevent="resetPassword">
      <p class="text-sm text-neutral-700" role="status">{{ status }}</p>
      <div class="grid gap-1.5">
        <label for="reset-code" class="text-sm font-semibold">Kode reset</label>
        <input id="reset-code" ref="codeInput" v-model="code" type="text" inputmode="numeric" autocomplete="one-time-code" required pattern="[0-9]{6}" maxlength="6" class="field" :aria-invalid="!!fieldErrors.code" aria-describedby="reset-code-error" />
        <p v-if="fieldErrors.code" id="reset-code-error" class="text-sm text-red-700" role="alert">{{ fieldErrors.code[0] }}</p>
      </div>
      <div class="grid gap-1.5">
        <label for="reset-password" class="text-sm font-semibold">Kata sandi baru</label>
        <input id="reset-password" v-model="password" type="password" autocomplete="new-password" required minlength="8" class="field" :aria-invalid="!!fieldErrors.password" aria-describedby="reset-password-hint" />
        <p id="reset-password-hint" class="text-xs" :class="fieldErrors.password ? 'text-red-700' : 'text-neutral-600'">{{ fieldErrors.password?.[0] ?? 'Minimal 8 karakter.' }}</p>
      </div>
      <div class="grid gap-1.5">
        <label for="reset-confirmation" class="text-sm font-semibold">Ulangi kata sandi baru</label>
        <input id="reset-confirmation" v-model="confirmation" type="password" autocomplete="new-password" required class="field" :aria-invalid="!!fieldErrors.password_confirmation" aria-describedby="reset-confirmation-error" />
        <p v-if="fieldErrors.password_confirmation" id="reset-confirmation-error" class="text-sm text-red-700" role="alert">{{ fieldErrors.password_confirmation[0] }}</p>
      </div>
      <button type="submit" class="btn-primary" :disabled="pending">Ubah kata sandi</button>
      <div class="flex flex-wrap gap-x-4 gap-y-2">
        <button type="button" class="min-h-10 text-sm font-semibold text-emerald-700 underline underline-offset-2" :disabled="pending" @click="sendCode">Kirim ulang kode</button>
        <button type="button" class="min-h-10 text-sm font-semibold text-emerald-700 underline underline-offset-2" :disabled="pending" @click="changeEmail">Ganti email</button>
      </div>
    </form>

    <p v-if="error" class="mt-4 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ error }}</p>

    <div class="mt-6 border-t border-neutral-200 pt-4 text-sm text-neutral-600">
      <p>Akun belum punya email? Hubungi cabang Pizza Fruzta untuk verifikasi manual.</p>
      <ul v-if="contacts.length" class="mt-2 grid gap-1">
        <li v-for="contact in contacts" :key="contact.id">
          <a :href="`tel:${contact.number}`" class="font-semibold text-emerald-700 underline underline-offset-2">{{ contact.name }} ({{ contact.phone }})</a>
        </li>
      </ul>
      <RouterLink :to="{ name: 'login', query: { redirect: route.query.redirect } }" class="mt-4 inline-flex min-h-10 items-center font-semibold text-emerald-700 underline underline-offset-2">
        Kembali ke halaman masuk
      </RouterLink>
    </div>
  </AuthShell>
</template>
