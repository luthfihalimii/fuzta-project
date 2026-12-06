import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  // Opsional: bila CORS backend belum dibuka, set VITE_API_URL=/api
  // dan arahkan target di bawah ke server backend lokal.
  // 8000 = Laravel (php artisan serve). 8080 = Reverb (WebSocket), BUKAN API.
  // Pakai 127.0.0.1, bukan localhost: Node bisa me-resolve localhost ke ::1
  // sementara `php artisan serve` hanya listen di IPv4.
  server: {
    proxy: { '/api': { target: 'http://127.0.0.1:8000', changeOrigin: true } },
  },
})
