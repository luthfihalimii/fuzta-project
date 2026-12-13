import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import { configureClient } from '@/api/client'
import { useAuthStore } from '@/stores/auth'
import './style.css'

const pinia = createPinia()
const app = createApp(App).use(pinia).use(router)

const auth = useAuthStore(pinia)
let handling401 = false

configureClient({
  getToken: () => auth.token,
  onUnauthorized: () => {
    if (handling401) return // beberapa request gagal bersamaan: tangani sekali saja
    handling401 = true

    auth.logout()
    const current = router.currentRoute.value

    // Halaman yang boleh dibuka tamu (mis. checkout) cukup menjadi mode tamu;
    // tidak perlu melempar pembeli ke layar login di tengah memesan.
    if (!current.meta.requiresAuth || current.name === 'login') {
      handling401 = false
      return
    }

    router
      .push({ name: 'login', query: { redirect: current.fullPath } })
      .finally(() => (handling401 = false))
  },
})

app.mount('#app')
