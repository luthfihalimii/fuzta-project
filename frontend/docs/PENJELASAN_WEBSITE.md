# Penjelasan Lengkap Website Fuzta Pizza

Dokumen ini menjelaskan **seluruh website customer Fuzta Pizza** dari sisi produk, arsitektur, halaman, komponen, state management, layanan API, aturan bisnis, desain, hingga cara menjalankan dan men-deploy-nya.

> Dokumen terkait yang sudah ada:
> - `docs/PRD.md` — kebutuhan produk dan ruang lingkup fitur.
> - `docs/FLOWCHART.md` — diagram alur halaman, checkout, auth, dan pelacakan.
> - `docs/API_DOCUMENTATION.md` — audit kontrak API backend Laravel.
>
> Dokumen ini fokus pada **penjelasan implementasi website** dan cara semua bagian saling terhubung.

---

## Daftar Isi

1. [Ringkasan Produk](#1-ringkasan-produk)
2. [Teknologi yang Digunakan](#2-teknologi-yang-digunakan)
3. [Cara Menjalankan Proyek](#3-cara-menjalankan-proyek)
4. [Konfigurasi Environment](#4-konfigurasi-environment)
5. [Struktur Folder](#5-struktur-folder)
6. [Arsitektur Aplikasi](#6-arsitektur-aplikasi)
7. [Routing dan Guard](#7-routing-dan-guard)
8. [Halaman / Views](#8-halaman--views)
9. [Komponen Utama](#9-komponen-utama)
10. [State Management (Pinia)](#10-state-management-pinia)
11. [Layanan API (Services)](#11-layanan-api-services)
12. [Tipe Data dan Pemetaan](#12-tipe-data-dan-pemetaan)
13. [Alur Bisnis Utama](#13-alur-bisnis-utama)
14. [Aturan Validasi dan Bisnis](#14-aturan-validasi-dan-bisnis)
15. [Desain dan Sistem Visual](#15-desain-dan-sistem-visual)
16. [Aksesibilitas](#16-aksesibilitas)
17. [Mode Demo (Mock)](#17-mode-demo-mock)
18. [Build, Deployment, dan Troubleshooting](#18-build-deployment-dan-troubleshooting)
19. [Batasan dan Placeholder](#19-batasan-dan-placeholder)
20. [Ringkasan File Penting](#20-ringkasan-file-penting)

---

## 1. Ringkasan Produk

Fuzta Pizza adalah **aplikasi web pemesanan pizza untuk customer** berbasis Single Page Application (SPA). Customer dapat:

- Melihat beranda promosi dan menu terlaris.
- Menjelajah menu, mencari produk, dan memfilter kategori.
- Memilih ukuran/varian serta topping dengan harga yang berubah langsung.
- Mengelola keranjang yang tersimpan di browser.
- Mendaftar dan masuk memakai **nomor HP + kata sandi**.
- Checkout dengan pilihan **ambil sendiri** atau **diantar**.
- Mendapat ongkir otomatis berdasarkan area dan kurir.
- Membuat pesanan dengan proteksi anti-duplikat.
- Melacak status pesanan lewat tautan publik.
- Melihat riwayat pesanan.
- Menyimpan hingga 10 alamat pengiriman.

Aplikasi ini **hanya untuk customer**. Dashboard staf (kasir, dapur, admin) berada di repo backend Laravel dan tidak dibangun di sini.

**Backend:** Laravel 13 dengan prefix `/api/v1` (repo terpisah).
**Frontend:** Vue 3 + TypeScript + Vite, memanggil REST API backend.

---

## 2. Teknologi yang Digunakan

| Kategori | Teknologi | Keterangan |
|---|---|---|
| Framework UI | Vue 3.5 | Composition API + `<script setup>` |
| Bahasa | TypeScript 5.6 (strict) | Tipe ketat, cek dengan `vue-tsc` |
| Build tool | Vite 5 | Dev server cepat + build produksi |
| Routing | Vue Router 4 | History mode + guard autentikasi |
| State | Pinia 2 | Store `auth`, `cart`, `order`, `toast` |
| Styling | Tailwind CSS 3 | Utility-first + class komponen kustom |
| PostCSS | Autoprefixer | Kompatibilitas vendor |
| Font | Archivo + Inter | Dimuat dari Google Fonts |
| Ikon | SVG inline + emoji | Tanpa library ikon tambahan |
| HTTP | `fetch` bawaan browser | Dibungkus `src/api/client.ts` |
| Format uang | `Intl.NumberFormat` | Rupiah tanpa desimal |
| Penyimpanan | `localStorage` + `sessionStorage` | Sesi, keranjang, pesanan terakhir |

Tidak ada library UI eksternal (Vuetify, Naive, dsb.). Seluruh tampilan dibangun dengan Tailwind dan komponen Vue sendiri.

---

## 3. Cara Menjalankan Proyek

### 3.1 Prasyarat

- Node.js 18+ (disarankan 20+)
- Bun 1.4.3
- Backend Laravel berjalan di `http://localhost:8000` (opsional jika memakai mode demo)

### 3.2 Langkah menjalankan

```bash
bun install --frozen-lockfile
copy .env.example .env.local   # Windows
# cp .env.example .env.local    # macOS/Linux
bun run dev
```

Buka alamat yang ditampilkan Vite, biasanya `http://localhost:5173`.

> **Penting:** restart dev server setiap kali mengubah `.env.local`.

### 3.3 Script Bun

| Perintah | Fungsi |
|---|---|
| `bun run dev` | Menjalankan Vite dev server dengan hot reload |
| `bun run build` | Cek tipe (`vue-tsc --noEmit`) lalu build produksi ke `dist/` |
| `bun run preview` | Menyajikan hasil build lokal untuk pengecekan |

### 3.4 Menghubungkan ke backend

1. Pastikan backend berjalan, mis. `php artisan serve` di port 8000.
2. Set di `.env.local`:

```env
VITE_USE_MOCK=false
VITE_API_URL=http://localhost:8000/api/v1
```

3. Restart `bun run dev`.
4. Bila CORS backend belum dibuka, gunakan proxy Vite:
   - Set `VITE_API_URL=/api`
   - Proxy `/api` sudah diarahkan ke `http://127.0.0.1:8000` di `vite.config.ts`.

> **Catatan port:** `8080` adalah WebSocket Reverb, **bukan** API HTTP. Contoh di `.env.example` yang menulis `http://localhost:8080/api` sudah usang. Gunakan `http://localhost:8000/api/v1`.

---

## 4. Konfigurasi Environment

Semua pembacaan env dipusatkan di `src/config/env.ts`:

```ts
export const useMock = import.meta.env.VITE_USE_MOCK === 'true'
```

Hanya nilai persis `"true"` yang mengaktifkan mode demo. Bila `VITE_USE_MOCK=true` pada build produksi, aplikasi menampilkan peringatan di console.

| Variabel | Contoh | Fungsi |
|---|---|---|
| `VITE_USE_MOCK` | `true` / `false` | `true` = data dummy, `false` = API sungguhan |
| `VITE_API_URL` | `http://localhost:8000/api/v1` | Base URL API backend |

File env yang ada:

- `.env.example` — contoh (nilai port perlu diperbarui).
- `.env.local` — konfigurasi lokal, tidak ikut ter-commit.
- `.env.production` — nilai produksi, ikut ter-commit dan **tidak boleh berisi rahasia**.

> Semua variabel berawalan `VITE_` akan ikut ter-inline ke bundle JavaScript dan dapat dilihat pengguna. Jangan pernah menaruh API key atau password di sana.

---

## 5. Struktur Folder

```
pizzafuzta/
├─ docs/                      Dokumentasi (PRD, API, flowchart, dokumen ini)
├─ public/
│  └─ favicon.png
├─ src/
│  ├─ api/
│  │  └─ client.ts            Wrapper fetch: base URL, timeout, JWT, ApiError
│  ├─ assets/                 Logo Fuzta, logo halal
│  ├─ components/
│  │  ├─ auth/                AuthShell (layout login/register)
│  │  ├─ checkout/            OrderSummaryCard
│  │  ├─ common/              PageHeader, StepIndicator, EmptyState, Toast
│  │  ├─ home/                Section-section beranda
│  │  ├─ layout/              Header, Footer, DemoBanner
│  │  └─ product/             ProductCard, ProductOptionsModal
│  ├─ composables/
│  │  └─ useDeliveryQuote.ts  Logika pencarian area + ongkir checkout
│  ├─ config/
│  │  ├─ env.ts               Flag mode demo
│  │  └─ social.ts            Tautan sosial opsional
│  ├─ data/
│  │  └─ mockProducts.ts      Produk dummy untuk mode demo
│  ├─ router/
│  │  └─ index.ts             Route + guard
│  ├─ services/               product, auth, order, delivery, address, mock
│  ├─ stores/                 auth, cart, order, toast (Pinia)
│  ├─ types/                  Kontrak data API dan UI
│  ├─ utils/                  format, phone, uuid
│  ├─ views/                  Halaman aplikasi
│  ├─ App.vue                 Kerangka global
│  ├─ main.ts                 Bootstrap aplikasi
│  └─ style.css               Tailwind + class komponen
├─ index.html
├─ package.json
├─ tailwind.config.ts
├─ vite.config.ts
├─ tsconfig.json
└─ env.d.ts
```

---

## 6. Arsitektur Aplikasi

### 6.1 Lapisan aplikasi

```
┌──────────────────────────────────────────┐
│ views/ + components/                     │  Tampilan & interaksi
└──────────────────┬───────────────────────┘
                   │ memakai
┌──────────────────▼───────────────────────┐
│ stores/ (Pinia)                          │  State global
│ auth · cart · order · toast              │
└──────────────────┬───────────────────────┘
                   │ memanggil
┌──────────────────▼───────────────────────┐
│ services/                                │  Akses data + mapping
│ product · auth · order · delivery · addr │
└──────────────────┬───────────────────────┘
                   │ memakai
┌──────────────────▼───────────────────────┐
│ api/client.ts                            │  fetch, timeout, token, error
└──────────────────┬───────────────────────┘
                   ▼
          Backend Laravel /api/v1
```

Aturan penting:

- **Komponen dan store tidak tahu** apakah sedang memakai mock atau API. Keputusan itu hanya ada di `services/*`.
- **`api/client.ts` tidak meng-import store atau router** untuk menghindari circular import. Token dan handler 401 disuntik sekali dari `main.ts` lewat `configureClient()`.
- Semua respons backend ber-`snake_case` dipetakan menjadi `camelCase` di service/type. ID angka diubah menjadi string agar aman di UI.

### 6.2 Bootstrap aplikasi (`src/main.ts`)

1. Membuat app Vue dan memasang Pinia + Router.
2. Mengambil `auth` store.
3. Mengonfigurasi API client:
   - `getToken` → token dari store.
   - `onUnauthorized` → logout + redirect ke login dengan `?redirect=...`.
4. Handler 401 diberi pengaman `handling401` agar beberapa request gagal bersamaan hanya memicu satu redirect.
5. `app.mount('#app')`.

### 6.3 Kerangka global (`src/App.vue`)

```
<a href="#main-content">Lompat ke konten utama</a>   ← skip link aksesibilitas
<div>
  <DemoBanner />        ← hanya tampil saat mode demo
  <Header />            ← navigasi + keranjang
  <main id="main-content">
    <RouterView />      ← halaman aktif
  </main>
  <Footer />
</div>
<ToastNotification />   ← notifikasi global
```

---

## 7. Routing dan Guard

Router memakai `createWebHistory()` dan lazy-load setiap halaman. `scrollBehavior` selalu kembali ke atas saat pindah halaman.

### 7.1 Daftar route

| Path | Nama | Akses | Keterangan |
|---|---|---|---|
| `/` | `home` | Publik | Beranda |
| `/menu` | `menu` | Publik | Daftar menu |
| `/cart` | `cart` | 🔒 Login | Keranjang |
| `/checkout` | `checkout` | 🔒 Login | Checkout |
| `/success` | `success` | 🔒 Login | Pesanan berhasil |
| `/orders` | `orders` | 🔒 Login | Riwayat pesanan |
| `/addresses` | `addresses` | 🔒 Login | Alamat tersimpan |
| `/orders/:token` | `order-status` | Publik | Lacak pesanan via token |
| `/profile` | `profile` | 🔒 Login | Profil |
| `/login` | `login` | Hanya tamu | Masuk |
| `/register` | `register` | Hanya tamu | Daftar |
| `/:pathMatch(.*)*` | `not-found` | Publik | Halaman 404 |

### 7.2 Guard `beforeEach`

```ts
if (to.meta.requiresAuth && !auth.isAuthenticated)
  return { name: 'login', query: { redirect: to.fullPath } }

if (to.name === 'success' && !order.lastOrder)
  return { name: 'orders' }

if (to.meta.guestOnly && auth.isAuthenticated)
  return { name: 'home' }
```

Arti:

- Halaman terkunci akan mengarahkan ke login sambil menyimpan tujuan asal.
- `/success` hanya bisa dibuka bila ada pesanan yang baru dibuat pada sesi ini.
- Halaman login/register tidak bisa dibuka bila sudah masuk.

### 7.3 Penanganan 401 global

Bila request terautentikasi mendapat 401:

1. `auth.logout()` dijalankan.
2. User diarahkan ke `/login?redirect=<halaman-sekarang>`.
3. Bila sudah di halaman login, tidak redirect lagi.

401 pada endpoint publik (mis. password login salah) **tidak** dianggap sesi berakhir karena request dikirim dengan `auth: false`.

---

## 8. Halaman / Views

### 8.1 Beranda — `HomeView.vue`

Menyusun delapan section berurutan:

| Section | Isi |
|---|---|
| `HeroSection` | Judul utama, CTA "Lihat Menu" & "Cara Pesan", badge halal/jam buka/jumlah cabang, kartu spotlight produk, strip 4 produk |
| `PromoGrid` | Dua kartu promo besar + tiga kartu ringkas (konten statis) |
| `HowToOrder` | Tiga langkah: pilih menu → atur keranjang → checkout |
| `BestSeller` | Empat produk pertama dari katalog, memakai `ProductCard` |
| `WhyFuzta` | Tiga alasan: adonan segar, halal, pesan tanpa antre |
| `GuaranteeSection` | Garansi + logo halal + keunggulan antar cepat/panas |
| `Testimonials` | Tiga ulasan contoh dengan rating bintang |
| `SocialCta` | CTA promo + tautan sosial (hanya tampil bila sudah dikonfigurasi) |

Hero mengambil data cabang dan produk secara mandiri agar badge jam buka, jumlah cabang, dan produk spotlight berasal dari API (atau mock).

### 8.2 Menu — `MenuView.vue`

Fitur:

- Memuat seluruh produk lewat `productService.getProducts()`.
- **Pencarian** berdasarkan nama dan deskripsi (case-insensitive).
- **Filter kategori** yang dibangun otomatis dari data produk, lengkap dengan jumlah item per kategori.
- State loading berupa skeleton, state error dengan tombol "Coba lagi" yang memanggil `productService.invalidate()`, dan state kosong dengan tombol reset filter.
- Menampilkan jumlah hasil, mis. "6 dari 10 menu".
- Setiap produk dirender oleh `ProductCard`.
- Menampilkan indikator langkah (Step 1: Menu).

### 8.3 Keranjang — `CartView.vue`

- Menampilkan setiap baris keranjang: gambar/emoji, nama, varian, topping, harga satuan, tombol hapus.
- Kontrol jumlah `− / +` dengan batas 1–99.
- Subtotal dihitung otomatis dari `harga satuan × jumlah`.
- Ringkasan **sticky** di desktop dan **bar bawah** di mobile dengan tombol checkout.
- Empty state bila keranjang kosong.
- Menampilkan indikator langkah (Step 2: Keranjang).

### 8.4 Checkout — `CheckoutView.vue`

Halaman paling kompleks. Alurnya:

1. **Muat cabang** (`GET /branches`) dan pilih cabang yang sedang buka sebagai default.
2. **Muat alamat tersimpan** (bila login) dan prefill alamat default.
3. **Pilih cara pengambilan:**
   - `pickup` — ongkir selalu Rp0, kurir "Ambil sendiri".
   - `delivery` — hanya aktif bila cabang `supports_delivery`. Bila tidak, radio dinonaktifkan.
4. **Pengiriman** (bila delivery):
   - Cari area dengan debounce 400 ms, minimal 2 karakter.
   - Pilih area dari hasil `GET /delivery/areas?query=`.
   - Ongkir dihitung lewat `POST /checkout/quote`.
   - Pilih kurir dari opsi yang tersedia.
5. **Data penerima:** nama, nomor HP, catatan (maks 500 karakter), dan alamat lengkap untuk delivery.
6. **Validasi lokal** sebelum submit, termasuk fokus otomatis ke field pertama yang salah.
7. **Buat pesanan** lewat `POST /orders` dengan header `Idempotency-Key`.
8. **Setelah sukses:** simpan pesanan terakhir, arahkan ke `/success`, lalu kosongkan keranjang.

Penanganan error khusus:

- **422** → error per-field dari Laravel ditampilkan di bawah input terkait.
- **502 saat membuat order** → pesanan sebenarnya sudah tersimpan, tetapi invoice DOKU gagal. Bila respons memuat `token`, user diarahkan ke halaman lacak dengan banner "pembayaran online tidak tersedia".
- **Gagal jaringan (status 0)** → `Idempotency-Key` **dipertahankan** agar retry tidak membuat pesanan ganda.

### 8.5 Sukses — `SuccessView.vue`

- Menampilkan nomor pesanan, cara ambil, status, dan total dari `order.lastOrder`.
- Bila backend mengembalikan `payment_url`, tampil tombol **"Bayar sekarang"**.
- Bila tidak ada pembayaran online, tampil pesan untuk konfirmasi ke kasir.
- Tombol "Lacak pesanan", "Riwayat pesanan", dan "Pesan lagi".
- Indikator langkah (Step 4: Selesai).

### 8.6 Lacak Pesanan — `OrderStatusView.vue`

- Route publik `/orders/:token`, **tidak butuh login**.
- Menampilkan linimasa status:
  `queued → accepted → preparing → ready → completed`
- Status `cancelled` ditampilkan terpisah tanpa linimasa.
- Rincian: pembayaran, cara ambil, kurir, status kirim, alamat, subtotal, ongkir, total.
- Rincian item: jumlah, nama, varian, topping, catatan, total baris.
- Tombol "Lacak pengiriman" bila backend memberi `tracking_url`.
- **Auto-refresh 15 detik**, berhenti saat status final (`completed`/`cancelled`), dan melewati pembaruan saat tab sedang tidak aktif.
- Bila polling gagal, data lama tetap dipertahankan.

### 8.7 Riwayat Pesanan — `OrdersView.vue`

- Memanggil `GET /me/orders?page=N`, 10 pesanan per halaman.
- Menampilkan nomor pesanan, tanggal (zona Asia/Jakarta), status, cara ambil, pembayaran, dan total.
- Chip status berwarna sesuai tahap.
- Paginasi "Sebelumnya / Berikutnya".
- Empty state dan error state dengan tombol coba lagi.
- Hanya menampilkan pesanan yang dibuat saat login.

### 8.8 Alamat Tersimpan — `AddressesView.vue`

- CRUD alamat lengkap: label, nama penerima, HP, area, alamat, catatan, default.
- Maksimal **10 alamat**; tombol tambah dinonaktifkan saat mencapai batas.
- Alamat pertama otomatis menjadi default; hanya satu default pada satu waktu.
- Pencarian area dengan debounce 400 ms.
- Validasi lokal: label wajib (maks 40), nama minimal 2, HP valid, alamat minimal 10, catatan maks 500.
- Bisa menambah, mengubah, menghapus (dengan konfirmasi), dan menjadikan default.

### 8.9 Profil — `ProfileView.vue`

- Memuat ulang profil dari `GET /me` saat halaman dibuka.
- Menampilkan inisial nama, nama, dan nomor HP terformat.
- Hanya **nama** yang dapat diubah (`PATCH /me`); nomor HP tidak bisa diubah.
- Tombol keluar.
- Tautan cepat ke riwayat pesanan dan alamat tersimpan.

### 8.10 Login — `LoginView.vue`

- Login memakai nomor HP + kata sandi.
- Validasi format nomor HP sebelum request.
- Tombol tampilkan/sembunyikan kata sandi.
- Redirect aman: hanya menerima path internal (`/...`), menolak URL luar untuk mencegah open redirect.
- Pesan bantuan khusus saat mode demo.
- Tautan ke register dan "Lanjut tanpa masuk" ke menu.

### 8.11 Register — `RegisterView.vue`

- Field: nama, nomor HP, kata sandi, ulangi kata sandi.
- Minimal kata sandi **8 karakter** (sama dengan backend).
- Indikator kekuatan kata sandi (lemah/cukup/kuat).
- Normalisasi nomor HP sebelum dikirim.
- Redirect aman ke halaman asal setelah berhasil.

### 8.12 404 — `NotFoundView.vue`

Halaman ramah dengan tombol kembali ke beranda dan menu.

---

## 9. Komponen Utama

### 9.1 Layout

| Komponen | Fungsi |
|---|---|
| `Header.vue` | Logo, navigasi Beranda/Menu, tautan Pesanan/Profil/Keluar, ikon keranjang dengan badge jumlah, menu mobile. Menutup menu otomatis saat route berubah dan saat tombol Esc. |
| `Footer.vue` | Logo, deskripsi, navigasi, logo halal, copyright. Menampilkan label "Mode demo — data dummy" bila mock aktif. |
| `DemoBanner.vue` | Pita kuning di atas halaman saat `VITE_USE_MOCK=true`. |
| `AuthShell.vue` | Layout dua kolom untuk login/register: panel merek di kiri, form di kanan. |

### 9.2 Produk

| Komponen | Fungsi |
|---|---|
| `ProductCard.vue` | Kartu produk: gambar/emoji, kategori, deskripsi, badge varian/topping, harga "mulai dari", jumlah di keranjang, tombol Tambah/Atur. Menampilkan toast setelah menambah. |
| `ProductOptionsModal.vue` | Modal pilihan varian (wajib), topping (opsional, multi-pilih), jumlah, dan total harga real-time. Fokus dikunci di dalam modal dan dikembalikan setelah ditutup. |

Detail perhitungan harga di modal:

```text
harga satuan = harga varian (atau harga dasar) + Σ price_delta topping
total baris  = harga satuan × jumlah
```

### 9.3 Checkout & umum

| Komponen | Fungsi |
|---|---|
| `OrderSummaryCard.vue` | Ringkasan item, subtotal, ongkir, estimasi, total, pesan error, dan tombol "Buat pesanan". |
| `PageHeader.vue` | Header halaman dengan eyebrow, judul, subtitle, dan slot aksi. |
| `StepIndicator.vue` | Indikator 4 langkah: Menu → Keranjang → Checkout → Selesai. |
| `EmptyState.vue` | Tampilan kosong dengan emoji, judul, deskripsi, dan slot tombol. |
| `ToastNotification.vue` | Notifikasi global di kanan bawah, mendukung antrean, hitungan `×N`, aksi tautan, jeda saat hover/fokus. |

### 9.4 Home sections

`HeroSection`, `PromoGrid`, `HowToOrder`, `BestSeller`, `WhyFuzta`, `GuaranteeSection`, `Testimonials`, `SocialCta`.

---

## 10. State Management (Pinia)

### 10.1 `auth` — `src/stores/auth.ts`

- Menyimpan sesi di `localStorage` dengan key **`pf_session`**.
- Bentuk sesi: `{ token, user: { id, name, phone }, expiresAt }`.
- Sesi lama yang memakai `email` dianggap tidak valid dan dihapus (karena backend customer memakai nomor HP).
- Aksi:
  - `login(phone, password)`
  - `register(name, phone, password)`
  - `refresh()` — ambil ulang profil dari `/me`
  - `updateName(name)` — ubah nama
  - `logout()` — hapus sesi lokal **dan** cabut token di server (fire-and-forget)
- Getter: `isAuthenticated`, `displayName`.

### 10.2 `cart` — `src/stores/cart.ts`

- Menyimpan item di `localStorage` dengan key **`pf_cart`**.
- Setiap baris punya **key unik**:

```text
`${productId}:${variantId ?? ''}:${idToppingTerurut}`
```

Artinya produk yang sama dengan varian/topping berbeda menjadi baris terpisah.

- Harga satuan final disimpan saat ditambahkan: harga varian (atau harga dasar) + total `priceDelta`.
- Jumlah dibatasi 1–99; menambah item yang sudah ada akan menambah kuantitas.
- Getter: `totalQuantity`, `subtotal`.
- Aksi: `addToCart`, `removeFromCart`, `updateQuantity`, `clearCart`, `quantityOf`.
- Perubahan otomatis disimpan ke localStorage lewat `watch` mendalam.

### 10.3 `order` — `src/stores/order.ts`

- Menyimpan **pesanan terakhir** di `sessionStorage` dengan key **`pf_last_order`**.
- Tujuannya agar `/success` tetap bisa dibuka setelah refresh dalam sesi yang sama.
- Aksi: `setLastOrder`, `clearLastOrder`.

### 10.4 `toast` — `src/stores/toast.ts`

- Mengelola antrean notifikasi global.
- Maksimal **4 toast** tampil bersamaan.
- Toast dengan `key` yang sama tidak ditumpuk, melainkan menambah hitungan `×2`, `×3`, dst.
- Durasi default 3 detik; bisa dijeda saat hover/fokus dan dilanjutkan lagi.

---

## 11. Layanan API (Services)

Semua service memakai `api` dari `src/api/client.ts`. Base URL berasal dari `VITE_API_URL`. Path di bawah ini relatif terhadap base tersebut (backend memakai prefix `/api/v1`).

### 11.1 `productService`

| Method | Endpoint | Keterangan |
|---|---|---|
| `getProducts(branchId?)` | `GET /products?branch_id=` | Bila `branchId` kosong, pakai cabang pertama yang buka |
| `getBranches()` | `GET /branches` | Untuk pemilih cabang |
| `setDefaultBranch(id)` | — | Mengganti cabang default di cache sesi |
| `invalidate()` | — | Menghapus cache katalog |

Detail:

- `GET /products` mewajibkan `branch_id`.
- Bila belum ada cabang terpilih, service mencari cabang yang `is_open`, lalu menyimpannya di cache sesi.
- Cache katalog berlaku **60 detik** per cabang.
- Ada `inflight` map agar Menu dan BestSeller tidak memicu request ganda.
- Cache tidak disimpan ke localStorage agar tidak basi.

### 11.2 `authService`

| Method | Endpoint | Auth |
|---|---|---|
| `login` | `POST /auth/login` | Tidak |
| `register` | `POST /auth/register` | Tidak |
| `me` | `GET /me` | Ya |
| `updateName` | `PATCH /me` | Ya |
| `revoke` | `POST /auth/logout` | Token eksplisit |

Catatan:

- Login/register mengirim nomor HP yang sudah dinormalisasi.
- `POST /auth/login` yang gagal mengembalikan **422**, bukan 401.
- Token backend berupa opaque token (bukan JWT), berlaku 30 hari menurut kontrak backend.

### 11.3 `orderService`

| Method | Endpoint | Keterangan |
|---|---|---|
| `quote` | `POST /checkout/quote` | Menghitung ongkir & opsi kurir |
| `createOrder` | `POST /orders` | Wajib header `Idempotency-Key` |
| `getOrder` | `GET /orders/{token}` | Publik, untuk lacak pesanan |
| `history` | `GET /me/orders?page=N` | 10 per halaman |

### 11.4 `deliveryService`

| Method | Endpoint | Keterangan |
|---|---|---|
| `searchAreas(query)` | `GET /delivery/areas?query=` | Minimal 2 karakter; error 502 diberi pesan ramah |

### 11.5 `addressService`

| Method | Endpoint | Keterangan |
|---|---|---|
| `list` | `GET /me/addresses` | Urut default dulu |
| `create` | `POST /me/addresses` | Alamat pertama otomatis default |
| `update` | `PATCH /me/addresses/{id}` | Parsial |
| `remove` | `DELETE /me/addresses/{id}` | 204 tanpa body |

Batas maksimal alamat: **10**.

### 11.6 `api/client.ts`

Fitur:

- Menghapus trailing slash dari base URL.
- Timeout default **15 detik** dengan `AbortController`.
- Header `Accept: application/json`; `Content-Type` hanya bila ada body.
- Menambahkan `Authorization: Bearer <token>` bila `auth` tidak dimatikan.
- Membaca body JSON atau teks.
- Melempar `ApiError` berisi:
  - `status` (0 = gagal koneksi/timeout),
  - `message`,
  - `data` mentah,
  - `errors` validasi Laravel `{ field: [pesan] }`.
- Pesan fallback untuk 401/403/404/5xx.
- Memanggil `onUnauthorized` hanya untuk 401 pada request terautentikasi.

---

## 12. Tipe Data dan Pemetaan

Folder `src/types/` memisahkan:

- **`Api*`** — bentuk mentah backend (`snake_case`, id angka).
- **Bentuk UI** — `camelCase`, id string.

| File | Tipe utama | Catatan |
|---|---|---|
| `product.ts` | `ApiProduct`, `Product`, varian, modifier | `base_price` → `price`, `image_url` → `imageUrl`, `price_delta` → `priceDelta` |
| `branch.ts` | `ApiBranch`, `Branch` | `is_open`, `supports_delivery` dipetakan |
| `auth.ts` | `ApiCustomer`, `AuthUser`, `AuthSession` | `expires_at` → `expiresAt` |
| `address.ts` | `ApiAddress`, `Address`, `AddressPayload` | `recipient_name` → `recipientName`, `is_default` → `isDefault` |
| `delivery.ts` | `ApiArea`, `Area` | Area tanpa id/nama diabaikan |
| `order.ts` | `ApiOrder`, `Order`, payload, ringkasan, meta | `payment_status`, `delivery_fee`, dll. |

Contoh pemetaan produk:

```ts
{
  id: String(raw.id),
  name: raw.name,
  description: raw.description ?? '',
  price: raw.base_price,
  imageUrl: raw.image_url ?? null,
  variants: raw.variants.map(v => ({ id: String(v.id), name: v.name, price: v.price })),
  modifierGroups: raw.modifier_groups.map(g => ({
    id: String(g.id),
    name: g.name,
    modifiers: g.modifiers.map(m => ({
      id: String(m.id),
      name: m.name,
      priceDelta: m.price_delta,
    })),
  })),
}
```

---

## 13. Alur Bisnis Utama

### 13.1 Alur belanja

```
Beranda → Menu → pilih varian/topping → Keranjang
        → [belum login] Login/Daftar → Checkout
        → Buat pesanan → Sukses → Lacak status
```

### 13.2 Alur checkout

```
Pilih cabang
  ├─ Ambil sendiri → ongkir 0
  └─ Diantar → cari area → hitung ongkir → pilih kurir
→ Isi data penerima
→ Validasi lokal
→ POST /orders + Idempotency-Key
→ Sukses (opsional bayar online)
```

### 13.3 Alur autentikasi

```
Register: nama + HP + sandi (≥8) → token → simpan sesi → redirect
Login:    HP + sandi → token → simpan sesi → redirect
401:      logout → /login?redirect=<halaman>
```

### 13.4 Alur lacak pesanan

```
/orders/:token → GET /orders/{token}
  → linimasa status
  → auto-refresh 15 detik
  → berhenti saat completed/cancelled
```

### 13.5 Idempotency-Key

Tujuan: mencegah pesanan ganda saat retry.

```text
Mulai checkout   → buat key UUID
Gagal jaringan   → key DIPERTAHANKAN, retry memakai key sama
Sukses           → key dihapus, checkout berikutnya memakai key baru
502 DOKU         → key dihapus, lanjut ke halaman status (order sudah ada)
```

### 13.6 Penyimpanan data di browser

| Key | Media | Isi |
|---|---|---|
| `pf_session` | localStorage | Token, user, expiry |
| `pf_cart` | localStorage | Item keranjang |
| `pf_last_order` | sessionStorage | Pesanan terakhir untuk halaman sukses |

---

## 14. Aturan Validasi dan Bisnis

### 14.1 Nomor HP

Aturan ada di `src/utils/phone.ts` dan **harus sama dengan backend**:

- Normalisasi `+62...` dan `62...` menjadi `08...`.
- Validasi akun/alamat: `^08\d{8,12}$`.
- Endpoint `POST /orders` memakai regex sedikit lebih longgar (`^08[0-9]{8,13}$`), jadi frontend selalu mengirim hasil normalisasi.

### 14.2 Kata sandi

- Register minimal **8 karakter**.
- Mode demo login menerima sandi minimal 6 karakter (khusus mock).

### 14.3 Pesanan

| Aturan | Nilai |
|---|---|
| Harga dihitung server | Frontend hanya menampilkan perkiraan |
| Varian wajib | Produk bervarian tidak bisa ditambahkan tanpa varian |
| Jumlah per baris | 1–99 |
| Catatan | Maks 500 karakter |
| Nama penerima | Minimal 2 karakter |
| Alamat lengkap | Minimal 10 karakter (delivery) |
| Cabang tutup | Backend menolak dengan 422 |
| Idempotency | Unik per `(branch_id, key)` |

### 14.4 Alamat

- Maksimal 10 alamat.
- Hanya satu default.
- Label wajib, maks 40 karakter.
- Nomor HP mengikuti aturan normalisasi.

---

## 15. Desain dan Sistem Visual

### 15.1 Palet warna (`tailwind.config.ts`)

| Token | Nilai | Penggunaan |
|---|---|---|
| `cream` | `#FDFBF6` | Latar utama hangat |
| `crust` | `#F6EEDF` | Aksen permukaan |
| `ink` | `#1C1917` | Teks utama |
| `tomato` | `#DC4B26` | Aksen harga/CTA penting |
| `emerald-*` | Tailwind | Warna brand utama (hijau) |
| `amber-*` | Tailwind | Aksen promo/hangat |

### 15.2 Tipografi

- **Archivo** untuk judul (tebal, rapat).
- **Inter** untuk teks isi.
- Dimuat dari Google Fonts di `index.html`.

### 15.3 Class komponen (`src/style.css`)

| Class | Fungsi |
|---|---|
| `.container-page` | Container max 6xl + padding |
| `.card` | Permukaan putih rounded + shadow + ring |
| `.eyebrow` | Label kecil uppercase merah tomat |
| `.page-title` | Judul halaman |
| `.section-title` | Judul section |
| `.display-hero` | Judul hero besar |
| `.lede` | Paragraf pengantar |
| `.btn-primary` | Tombol utama hijau |
| `.btn-amber` | Tombol aksen kuning |
| `.btn-ghost` | Tombol transparan |
| `.field` | Input/select/textarea standar |
| `.field-invalid` | State error |
| `.chip` / `.chip-active` / `.chip-idle` | Filter kategori |
| `.skeleton` | Placeholder loading |

### 15.4 Detail visual

- Tekstur `grain` halus di latar agar tidak datar.
- Section berwarna memakai efek tepi sobek (`torn-bottom`, `torn-both`).
- Gradien `basil-glow` (hijau) dan `amber-glow` (kuning).
- Animasi: `pop-in`, `fade-up`, `float`, `slide-up`, `shimmer`.
- Fokus keyboard memakai outline kuning.
- Menghormati `prefers-reduced-motion`.

### 15.5 Responsif

- Mobile-first dengan breakpoint `sm`, `md`, `lg`.
- Header berubah menjadi menu hamburger di mobile.
- Keranjang punya ringkasan lengket di desktop dan bar bawah di mobile.
- Grid produk 1 → 2 → 3/4 kolom.
- Ditargetkan tetap nyaman di lebar 360 px tanpa scroll horizontal.

---

## 16. Aksesibilitas

Yang sudah diterapkan:

- Skip link "Lompat ke konten utama".
- Landmark semantik: `header`, `nav`, `main`, `footer`, `section`.
- `aria-label` pada tombol ikon (keranjang, tutup, tambah/kurangi).
- `aria-live` untuk jumlah keranjang, toast, dan update status.
- `role="alert"` untuk pesan error.
- Modal:
  - `role="dialog"`, `aria-modal="true"`,
  - fokus dipindah ke dialog saat dibuka,
  - fokus dikunci (Tab/Shift+Tab),
  - Esc menutup,
  - scroll body dikunci,
  - fokus dikembalikan ke elemen sebelumnya.
- Label form eksplisit (`<label for>`), `aria-invalid`, `aria-describedby`.
- Fokus otomatis ke field pertama yang salah saat submit.
- Dukungan `prefers-reduced-motion`.

---

## 17. Mode Demo (Mock)

Aktifkan dengan:

```env
VITE_USE_MOCK=true
```

Yang terjadi:

| Bagian | Perilaku mock |
|---|---|
| Banner | Pita "Mode demo — memakai data dummy" tampil |
| Produk | Memakai `src/data/mockProducts.ts` (6 pizza) |
| Cabang | `getBranches()` mengembalikan array kosong |
| Login | Nomor HP apa saja + sandi minimal 6 karakter |
| Register | Sandi minimal 8 karakter |
| Produk/katalog | Delay 400 ms, lalu data dummy |
| Quote ongkir | Pickup gratis; delivery: Gojek 15.000 / JNE 21.000 |
| Buat pesanan | Mengembalikan `PF-MOCK-xxxxxx`, total 0 |
| Lacak pesanan | Melempar error "tidak tersedia di mode demo" |
| Riwayat & alamat | Kosong |
| Revoke token | Tidak melakukan apa-apa |

> **Catatan:** karena mock `getBranches()` kosong, alur checkout lengkap **tidak bisa diselesaikan di mode demo** (tidak ada cabang yang bisa dipilih). Mode demo cocok untuk melihat tampilan beranda, menu, keranjang, dan form, bukan untuk uji checkout end-to-end. Gunakan backend sungguhan untuk uji alur penuh.

---

## 18. Build, Deployment, dan Troubleshooting

### 18.1 Build produksi

```bash
bun run build
```

Perintah ini menjalankan:

1. `vue-tsc --noEmit` — memastikan tidak ada error TypeScript.
2. `vite build` — menghasilkan folder `dist/`.

Hasil `dist/` bisa di-host di layanan statis apa pun (Netlify, Vercel, Nginx, dsb.).

Karena memakai history mode, server harus mengarahkan semua path ke `index.html` (SPA fallback).

### 18.2 Checklist sebelum deploy

- [ ] `VITE_USE_MOCK=false`
- [ ] `VITE_API_URL` menunjuk ke API produksi (termasuk `/api/v1` bila backend memakai prefix itu)
- [ ] CORS backend mengizinkan domain frontend
- [ ] `bun run build` lolos tanpa error
- [ ] Uji login, menu, checkout, lacak pesanan di environment produksi

### 18.3 Troubleshooting umum

| Gejala | Kemungkinan penyebab | Solusi |
|---|---|---|
| Data tetap dummy | `VITE_USE_MOCK=true` | Set `false`, restart dev server |
| Semua request gagal | Base URL salah / port tertukar | Gunakan `http://localhost:8000/api/v1`, bukan 8080 |
| CORS error | Backend belum mengizinkan origin | Buka CORS atau pakai proxy `/api` |
| 401 berulang | Token kedaluwarsa/dicabut | Login ulang; sesi otomatis dibersihkan |
| Harga/ongkir tidak muncul | Area belum dipilih atau cabang tidak mendukung delivery | Pilih area; pastikan `supports_delivery=true` |
| Pesanan ganda | `Idempotency-Key` berubah saat retry | Jangan refresh form saat retry; gunakan mekanisme yang ada |
| Halaman 404 saat refresh di server | SPA fallback belum diatur | Arahkan semua route ke `index.html` |
| Font/warna tidak berubah | Vite tidak memuat ulang config Tailwind | Restart dev server |

---

## 19. Batasan dan Placeholder

Bagian yang sengaja belum atau tidak termasuk MVP:

| Hal | Status |
|---|---|
| Checkout tamu tanpa login | Tidak didukung (frontend mewajibkan login) |
| Reset kata sandi / OTP | Belum ada |
| Verifikasi email | Tidak ada (akun memakai nomor HP) |
| Batalkan pesanan oleh customer | Tidak ada endpoint |
| Halaman detail produk `/menu/:id` | Tidak ada endpoint detail |
| Notifikasi push/email | Belum ada |
| Program loyalitas/poin | Di luar MVP |
| Promo & testimoni | Masih konten statis/contoh |
| Tautan sosial | Kosong sampai akun resmi diisi di `src/config/social.ts` |
| Gambar produk | Placeholder emoji bila `image_url` null |
| Pembayaran online | Bergantung DOKU; bila gagal, alur bayar di kasir |
| Pengiriman | Bergantung Biteship; bila tidak tersedia, delivery dinonaktifkan |
| Mode demo checkout | Tidak lengkap karena daftar cabang mock kosong |

---

## 20. Ringkasan File Penting

| File | Peran |
|---|---|
| `src/main.ts` | Bootstrap Vue, Pinia, Router, konfigurasi API client |
| `src/App.vue` | Kerangka global + skip link + toast |
| `src/router/index.ts` | Daftar route + guard auth/guest/success |
| `src/api/client.ts` | Fetch wrapper, timeout, Bearer token, `ApiError` |
| `src/config/env.ts` | Flag mode demo |
| `src/stores/auth.ts` | Sesi login + profil |
| `src/stores/cart.ts` | Keranjang + persistensi |
| `src/stores/order.ts` | Pesanan terakhir untuk halaman sukses |
| `src/stores/toast.ts` | Notifikasi global |
| `src/services/productService.ts` | Katalog, cabang, cache |
| `src/services/authService.ts` | Login/register/profil/logout |
| `src/services/orderService.ts` | Quote, buat pesanan, lacak, riwayat |
| `src/services/deliveryService.ts` | Pencarian area pengiriman |
| `src/services/addressService.ts` | CRUD alamat tersimpan |
| `src/composables/useDeliveryQuote.ts` | Logika area + ongkir checkout |
| `src/views/CheckoutView.vue` | Halaman checkout paling kompleks |
| `src/views/OrderStatusView.vue` | Pelacakan pesanan + polling |
| `src/components/product/ProductOptionsModal.vue` | Pemilih varian/topping |
| `src/style.css` | Sistem desain dan class komponen |
| `tailwind.config.ts` | Warna, font, radius, shadow, animasi |

---

## Penutup

Website Fuzta Pizza adalah SPA Vue 3 yang memisahkan tampilan, state, dan akses data dengan rapi:

- **Views/components** fokus pada UI.
- **Stores Pinia** menyimpan state lintas halaman.
- **Services** menjadi satu-satunya lapisan yang tahu mock vs API dan melakukan pemetaan data.
- **API client** menangani token, timeout, error, dan 401 secara terpusat.

Dengan struktur ini, mengganti backend, menambah halaman, atau mengaktifkan mode demo cukup dilakukan di lapisan yang sesuai tanpa membongkar seluruh aplikasi.
