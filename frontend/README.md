# Fuzta Pizza (Vue 3 + TypeScript + Tailwind + Vue Router + Pinia)

    bun install --frozen-lockfile
    cp .env.example .env.local
    bun run dev

Restart dev server setiap kali mengubah `.env.local`.

## Mode demo vs backend
- `VITE_USE_MOCK=true`  : data dummy (pita "Mode demo" tampil). Untuk demo UI ke tim.
- `VITE_USE_MOCK=false` : request sungguhan ke `VITE_API_URL`.
- Hanya `src/services/*` yang mengenal flag ini. Komponen dan store tidak.

## Alur pesan (disederhanakan)
Menu -> Tambah -> **Checkout (satu halaman)** -> Status pesanan. Tanpa login, tanpa halaman keranjang.
Cabang dan "Ambil sendiri / Diantar" dipilih sekali di bar bawah header. Detail: `docs/PERUBAHAN_ALUR.md`.

## Struktur
- `src/api/client.ts`  wrapper fetch: base URL, header bearer, error global, 401 -> logout (+ redirect login hanya di halaman yang butuh login)
- `src/services/`      productService, authService, orderService, addressService, deliveryService (mock atau API)
- `src/stores/`        auth, cart, order, branch, toast (Pinia). `branch` = cabang + cara ambil yang dipilih
- `src/router/`        route + guard (requiresAuth, guestOnly). `/cart` dan `/success` hanya redirect
- `src/types/`         kontrak data
- `src/components/`    layout (Header, OrderModeBar), cart (CartBar), common, product, home
- `src/views/`         Home, Menu, Checkout, OrderStatus (juga halaman "pesanan diterima"), Orders, Profile, Addresses, Login, Register, NotFound

## Saat dokumentasi API backend datang
1. Sesuaikan `src/types/*` dengan nama key JSON.
2. Sesuaikan path endpoint (dan pemetaan respons bila beda) di `src/services/*`.
3. Set `VITE_USE_MOCK=false`. Minta backend membuka CORS untuk http://localhost:5173,
   atau pakai proxy Vite (`VITE_API_URL=/api`).

## Placeholder
Emoji untuk gambar makanan masih contoh. PromoGrid, GuaranteeSection, dan Testimonials tidak lagi dipasang di beranda (isinya masih contoh).
