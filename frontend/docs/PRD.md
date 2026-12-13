# PRD — Fuzta Pizza (Aplikasi Customer)

**Versi:** 1.0 (final)
**Tanggal:** 5 November 2026
**Repo frontend:** `github.com/syhabaz/PIZZAFUZTA`
**Backend:** `github.com/luthfihalimii/fuzta-project` (Laravel 13, `/api/v1`)

---

## 1. Ringkasan Produk

Aplikasi web untuk **customer** memesan pizza secara online: melihat menu, memilih
ukuran & topping, checkout (ambil sendiri / diantar), membayar, dan melacak status
pesanan.

Aplikasi ini **terpisah** dari dashboard staf. Dashboard staf (POS, dapur, admin)
ada di dalam repo Laravel dengan Inertia + session, tidak dibangun di sini.

---

## 2. Pengguna & Peran

| Peran | Sistem | Login | Tabel |
|---|---|---|---|
| **Customer** | repo ini (Vue SPA) | nomor HP + password | `customers` |
| Kasir / Dapur / Owner | Laravel (Inertia) | email + password | `users` |

Di aplikasi ini hanya ada satu peran: **customer**.

---

## 3. Masalah yang Diselesaikan

1. Customer harus menelepon untuk memesan — tidak ada kanal mandiri.
2. Tidak ada cara mengetahui status pesanan setelah dipesan.
3. Checkout berulang selalu mengetik alamat dari nol.
4. Harga & total rawan salah jika dihitung manual.

---

## 4. Ruang Lingkup

### 4.1 Termasuk (dibangun)

| # | Fitur | Status |
|---|---|---|
| F1 | Beranda: hero, promo, cara pesan, menu terlaris, keunggulan, garansi, testimoni, CTA | ✅ |
| F2 | Menu: daftar produk, pencarian, filter kategori | ✅ |
| F3 | Pemilih ukuran (varian) + topping (modifier) dengan harga real-time | ✅ |
| F4 | Keranjang: ubah jumlah, hapus, subtotal, tersimpan di localStorage | ✅ |
| F5 | Registrasi akun (nama, nomor HP, kata sandi ≥8) | ✅ |
| F6 | Login dengan nomor HP | ✅ |
| F7 | Profil: ubah nama, lihat nomor HP | ✅ |
| F8 | Checkout: pilih cabang, ambil/diantar, cari area, pilih kurir, ongkir | ✅ |
| F9 | Anti-duplikat pesanan (`Idempotency-Key`) | ✅ |
| F10 | Halaman sukses + tombol bayar (bila `payment_url` ada) | ✅ |
| F11 | Lacak status pesanan (publik, tanpa login), auto-refresh 15 detik | ✅ |
| F12 | Riwayat pesanan dengan paginasi 10/halaman | ✅ |
| F13 | Alamat tersimpan: CRUD, maks 10, satu default | ✅ |
| F14 | Desain responsif + aksesibilitas dasar (skip link, aria, trap fokus) | ✅ |

### 4.2 Tidak termasuk (di luar MVP)

| Fitur | Alasan |
|---|---|
| Verifikasi email | Tabel `customers` backend tidak punya kolom `email` |
| Reset kata sandi / OTP | Backend belum punya kanal SMS/email |
| Checkout tamu tanpa login | Backend mendukung, frontend mewajibkan login |
| Batalkan pesanan oleh customer | Tidak ada endpoint-nya |
| Detail produk (`/menu/:id`) | Tidak ada endpoint `GET /products/{id}` |
| Notifikasi push / email | Belum ada infrastruktur |
| Program loyalitas / poin | Di luar MVP |

---

## 5. Alur Utama

Lihat `docs/FLOWCHART.md` untuk diagram lengkap.

**Alur belanja:**
```
Beranda → Menu → Atur (varian+topping) → Keranjang
        → [belum login] Login/Daftar → Checkout
        → Buat pesanan → Sukses (bayar) → Lacak status
```

**Alur checkout:**
```
Pilih cabang → Ambil sendiri / Diantar
  ├─ Ambil: ongkir 0
  └─ Diantar: cari area → pilih kurir → ongkir terisi
→ Isi penerima → Buat pesanan (Idempotency-Key)
```

---

## 6. Aturan Bisnis

| Aturan | Nilai | Sumber |
|---|---|---|
| Harga | Integer rupiah, dihitung **server** | `PriceOrderItems` |
| Harga satuan | Harga varian bila ada; jika tidak `base_price` + topping | `PriceOrderItems` |
| Varian wajib | Produk bervarian menolak checkout tanpa `variant_id` | `422` backend |
| Nomor HP | Dinormalkan `+62`/`62` → `08`; validasi `^08\d{8,12}$` | `PhoneNumber` |
| Kata sandi | Minimal 8 karakter | `RegisterCustomerRequest` |
| Idempotency | Unik per `(branch_id, key)`; replay pemilik lain → `409` | `CreateCustomerOrder` |
| Cabang tutup | `POST /orders` → `422` "Cabang sedang tutup." | `CreateCustomerOrder` |
| Order dapur | Hanya `payment_status = paid` tampil di dapur | `visibleToKitchen` |
| Alamat | Maks 10 per customer, satu default | `CreateCustomerAddress` |
| Token customer | 40 karakter, berlaku 30 hari, opaque (bukan JWT) | `IssueCustomerToken` |

---

## 7. Kebutuhan Teknis

| Aspek | Nilai |
|---|---|
| Framework | Vue 3.5 + TypeScript (strict) + Vite 5 |
| State | Pinia (`auth`, `cart`, `order`, `toast`) |
| Routing | Vue Router 4, guard `requiresAuth` / `guestOnly` |
| Styling | Tailwind 3, token `cream`/`crust`/`tomato` |
| Tipografi | Archivo (judul), Inter (isi) |
| Base API | `http://localhost:8000/api/v1` (dev) |
| Auth | Bearer token di `localStorage` (`pf_session`) |
| Keranjang | `localStorage` (`pf_cart`) |

---

## 8. Kriteria Penerimaan

- [ ] `npm run build` keluar dengan kode 0 (vue-tsc + vite).
- [ ] Beranda menampilkan produk dari API, bukan data mock.
- [ ] Produk bervarian membuka modal; harga berubah saat pilihan berubah.
- [ ] Total di keranjang = Σ(harga satuan × jumlah) dan cocok dengan server.
- [ ] Checkout mengirim `Idempotency-Key`; retry tidak membuat pesanan ganda.
- [ ] Status pesanan menyegarkan sendiri dan berhenti saat final.
- [ ] Riwayat hanya menampilkan pesanan yang dibuat sambil login.
- [ ] Halaman dapat dipakai di lebar 360px tanpa scroll horizontal.

---

## 9. Risiko & Ketergantungan

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Kredensial DOKU kosong | Semua pesanan `unpaid`, tidak muncul di dapur | Alur "bayar di kasir" sudah ditangani |
| API key Biteship kosong | Fitur diantar tidak bisa dipakai | Radio "Diantar" dinonaktifkan otomatis |
| `delivery_area_id` hanya di DB lokal | Hilang bila DB di-reset | Perlu dimasukkan ke seeder |
| `composer.json` minta PHP ^8.3 tapi lock butuh ≥8.4.1 | Install gagal di 8.3 | Pakai PHP 8.4 |
| Dev server tidak memuat ulang `tailwind.config.ts` | Font/warna tidak berubah | Restart dev server setelah ubah config |

---

## 10. Status Verifikasi

| Uji | Status |
|---|---|
| Build (vue-tsc + vite) | ✅ lolos |
| API cabang & produk | ✅ diuji langsung |
| Register / login / `/me` | ✅ diuji langsung |
| CRUD alamat | ✅ diuji langsung |
| Buat pesanan + idempotency | ✅ diuji langsung (502 DOKU ditangani) |
| Lacak pesanan (`/orders/{token}`) | ✅ diuji langsung |
| Riwayat (`/me/orders`) | ✅ diuji langsung |
| Alur diantar end-to-end | ⛔ terhalang Biteship |
| Pembayaran QRIS end-to-end | ⛔ terhalang DOKU |
