import { createRouter, createWebHistory } from 'vue-router'
import { useMock } from '@/config/env'
import { useAuthStore } from '@/stores/auth'
import { useOrderStore } from '@/stores/order'

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
    guestOnly?: boolean
  }
}

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', name: 'home', component: () => import('@/views/HomeView.vue') },
    { path: '/tentang', name: 'about', component: () => import('@/views/AboutView.vue') },
    { path: '/menu', name: 'menu', component: () => import('@/views/MenuView.vue') },
    // Halaman Keranjang dihapus: keranjang diedit langsung di Checkout. Tautan lama tetap bekerja.
    { path: '/cart', name: 'cart', redirect: { name: 'checkout' } },
    // Checkout terbuka untuk tamu (tanpa login); backend memang menerima pesanan tamu.
    { path: '/checkout', name: 'checkout', component: () => import('@/views/CheckoutView.vue') },
    // Halaman Sukses digabung ke halaman status pesanan. Tautan lama diarahkan ke sana.
    {
      path: '/success',
      name: 'success',
      redirect: () => {
        const token = useOrderStore().lastToken
        return token
          ? { name: 'order-status', params: { token }, query: { new: '1' } }
          : { name: 'home' }
      },
    },
    { path: '/orders', name: 'orders', component: () => import('@/views/OrdersView.vue'), meta: { requiresAuth: true } },
    { path: '/addresses', name: 'addresses', component: () => import('@/views/AddressesView.vue'), meta: { requiresAuth: true } },
    // Lacak pesanan pakai token: publik, tidak butuh login.
    { path: '/orders/:token', name: 'order-status', component: () => import('@/views/OrderStatusView.vue') },
    { path: '/profile', name: 'profile', component: () => import('@/views/ProfileView.vue'), meta: { requiresAuth: true } },
    { path: '/login', name: 'login', component: () => import('@/views/LoginView.vue'), meta: { guestOnly: true } },
    { path: '/register', name: 'register', component: () => import('@/views/RegisterView.vue'), meta: { guestOnly: true } },
    {
      path: '/reset-password',
      name: 'reset-password',
      component: () => import('@/views/ResetPasswordView.vue'),
      meta: { guestOnly: true },
      beforeEnter: () => useMock ? { name: 'login' } : true,
    },
    { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('@/views/NotFoundView.vue') },
  ],
  scrollBehavior: (to) => (to.hash ? { el: to.hash, behavior: 'smooth' } : { top: 0 }),
})

router.beforeEach((to) => {
  const auth = useAuthStore()

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }
  if (to.meta.guestOnly && auth.isAuthenticated) {
    return { name: 'home' }
  }
})

export default router
