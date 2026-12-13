> **Catatan:** alur di dokumen ini adalah versi lama. Keranjang, wajib login saat checkout, dan halaman Sukses sudah diganti.
> Lihat `docs/PERUBAHAN_ALUR.md` untuk alur terbaru.

# Flowchart — Fuzta Pizza

Diagram alur aplikasi customer. Semua langkah bersumber dari kode di `src/`.

---

## 1. Peta Aplikasi (halaman & route)

```
                        ┌──────────────┐
                        │   Beranda    │  /            (publik)
                        └──────┬───────┘
                               │
                        ┌──────▼───────┐
                        │    Menu      │  /menu        (publik)
                        └──────┬───────┘
                               │ pilih varian/topping
                        ┌──────▼───────┐
                        │  Keranjang   │  /cart        🔒 login
                        └──────┬───────┘
                               │
                        ┌──────▼───────┐
                        │  Checkout    │  /checkout    🔒 login
                        └───┬──────┬───┘
                            │      │
                   sukses   │      │  502 (DOKU down)
                            ▼      ▼
                    ┌───────────┐  ┌──────────────────┐
                    │  Sukses   │  │  Lacak pesanan   │
                    │ /success  │  │ /orders/:token   │
                    └───────────┘  └──────────────────┘
                                         (publik)

     Akun:
     /login     (hanya tamu)      /register  (hanya tamu)
     /profile   🔒                /orders    🔒
     /addresses 🔒
```

🔒 = `meta.requiresAuth` → dialihkan ke `/login?redirect=...`

---

## 2. Alur Belanja (customer)

```
┌─────────┐
│ MULAI   │
└────┬────┘
     ▼
┌─────────────────────────────┐
│ Buka /menu                  │
│ → GET /branches             │  pilih cabang buka
│ → GET /products?branch_id=N │
└─────────────┬───────────────┘
              ▼
      ┌───────────────┐
      │ Punya varian? │
      └───┬───────┬───┘
        ya│     tidak│
          ▼        │
 ┌────────────────┐│
 │ Modal: pilih   ││
 │ ukuran+topping ││
 └────────┬───────┘│
          └────┬───┘
               ▼
    ┌──────────────────────┐
    │ cart.addToCart()     │  key = produk:varian:topping
    │ → localStorage       │
    └──────────┬───────────┘
               ▼
         ┌───────────┐
         │  /cart    │
         └─────┬─────┘
               ▼
       ┌──────────────┐
       │ Sudah login? │
       └──┬───────┬───┘
        ya│   tidak│
          │        ▼
          │  ┌──────────────┐
          │  │ /login atau   │
          │  │ /register     │
          │  └──────┬───────┘
          │         │  redirect kembali
          ▼         ▼
      ┌───────────────┐
      │  /checkout    │
      └───────────────┘
```

---

## 3. Alur Checkout (detail)

```
┌──────────────────────────┐
│ /checkout                │
└────────────┬─────────────┘
             ▼
  ┌────────────────────────┐
  │ Muat data paralel:     │
  │ • GET /branches        │
  │ • GET /me/addresses    │  (prefill alamat default)
  └───────────┬────────────┘
              ▼
    ┌─────────────────────┐
    │ Pilih cabang        │
    └──────────┬──────────┘
               ▼
    ┌─────────────────────────┐
    │ Ambil sendiri / Diantar │
    └────┬────────────────┬───┘
     pickup│         delivery│
         ▼                 ▼
  ┌──────────────┐   ┌──────────────────────┐
  │ ongkir = 0   │   │ supports_delivery?   │
  │ kurir:       │   └──────┬───────────────┘
  │ "Ambil       │      ya  │   tidak
  │  sendiri"    │          ▼      ▼
  └──────┬───────┘   ┌──────────┐ ┌──────────────┐
         │           │ Cari area│ │ radio        │
         │           │ (debounce│ │ dinonaktifkan│
         │           │  400ms)  │ └──────────────┘
         │           └────┬─────┘
         │                ▼
         │           ┌────────────────────┐
         │           │ POST /checkout/    │
         │           │ quote              │
         │           │ → opsi kurir+fee   │
         │           └────────┬───────────┘
         │                    ▼
         │           ┌────────────────────┐
         │           │ Pilih kurir        │
         │           └────────┬───────────┘
         └────────────┬───────┘
                      ▼
          ┌───────────────────────┐
          │ Isi nama, HP, catatan │
          └───────────┬───────────┘
                      ▼
            ┌──────────────────┐
            │ Validasi lokal   │  HP dinormalkan +62→08
            └────────┬─────────┘
                 valid│  tidak valid
                      ▼        ▼
            ┌──────────────┐ ┌──────────────┐
            │ POST /orders │ │ fokus field  │
            │ + Idempotency│ │ pertama salah│
            └──────┬───────┘ └──────────────┘
                   ▼
     ┌─────────────────────────────┐
     │ Respons?                    │
     ├──────────┬──────────┬───────┤
     │ 201/200  │   422    │  502  │
     ▼          ▼          ▼
 ┌────────┐ ┌────────┐ ┌────────────────────┐
 │ Sukses │ │ error  │ │ order TERSIMPAN,   │
 │        │ │ /field │ │ invoice DOKU gagal │
 └───┬────┘ └────────┘ └─────────┬──────────┘
     ▼                           ▼
 /success                  /orders/:token
 + payment_url             ?payment=unavailable
 (bila ada)                banner "bayar di kasir"
```

**Idempotency-Key:**
```
checkout mulai ──► key = uuid()            (sekali)
     │
     ├─ gagal jaringan ──► key DIPERTAHANKAN ──► retry pakai key sama
     ├─ 502 DOKU       ──► key baru (order sudah ada, lanjut ke status)
     └─ sukses         ──► key dihapus ──► checkout berikutnya key baru
```

---

## 4. Alur Autentikasi

```
┌──────────┐
│ /register│  nama, HP, sandi(≥8), ulangi
└────┬─────┘
     ▼
POST /auth/register  { name, phone, password }
     │
     ├─ 201 ──► { customer, token(40), expires_at(30 hari) }
     │            └─► simpan localStorage 'pf_session'
     │            └─► redirect ke ?redirect atau '/'
     └─ 422 ──► errors.phone: "Nomor HP sudah terdaftar."

┌────────┐
│ /login │  HP + sandi
└───┬────┘
    ▼
POST /auth/login { phone, password }
    │
    ├─ 200 ──► sesi baru (token lama tetap valid)
    └─ 422 ──► "Nomor HP atau password salah."

Cookie/token kedaluwarsa:
    request apa pun ──► 401 ──► auth.logout()
                              ──► redirect /login?redirect=<halaman>
```

Catatan: login gagal = **422**, bukan 401. 401 khusus token bearer bermasalah.

---

## 5. Alur Lacak Pesanan

```
/orders/:token   (publik, tanpa login)
     │
     ▼
GET /orders/{token}
     │
     ├─ 200 ──► tampilkan linimasa
     │            queued → accepted → preparing → ready → completed
     │
     └─ 404 ──► "Pesanan tidak ditemukan"

Auto-refresh:
     setInterval 15 detik
       ├─ tab tersembunyi?  → lewati
       ├─ status final?     → hentikan
       └─ request gagal?    → data lama DIPERTAHANKAN
```

---

## 6. Alur Riwayat & Alamat

```
/orders                     🔒
  GET /me/orders?page=N ──► 10/halaman, terbaru dulu
  ├─ kosong ──► "Belum ada pesanan"
  └─ ada    ──► klik → /orders/:token

/addresses                  🔒
  GET    /me/addresses
  POST   /me/addresses        (maks 10, pertama otomatis default)
  PATCH  /me/addresses/{id}   (parsial; default lama → nonaktif)
  DELETE /me/addresses/{id}   → 204
```

Alamat tersimpan **tidak otomatis** dipakai saat checkout — hanya prefill dropdown.

---

## 7. Alur Data (lapisan)

```
komponen / views
       │
       ▼
    stores (Pinia)        auth · cart · order · toast
       │
       ▼
   services                product · auth · order · delivery · address
       │                  (map snake_case → camelCase, id → string)
       ▼
   api/client.ts          fetch + timeout + Bearer + ApiError
       │
       ▼
  /api/v1  (Laravel)
```

Aturan: `client.ts` tidak meng-import store/router; hook `getToken` &
`onUnauthorized` disuntik sekali dari `main.ts`.

---

## 8. Titik Temu dengan Staf

```
CUSTOMER                      STAF (Laravel)
────────                      ──────────────
POST /orders                  POST /pos/orders
      │                             │
      └──────────┬──────────────────┘
                 ▼
        tabel `orders` (queued)
                 │
     ┌───────────┴────────────┐
     ▼                        ▼
unpaid                    paid
❌ tidak tampil dapur     ✅ tampil /kitchen
     │                        │
     │ bayar QRIS (DOKU)      │
     ▼                        │
webhook SUCCESS → paid ───────┘
     │
     ▼
OrderPaymentChanged → WebSocket kitchen.{branch_id}
                    → polling 5 dtk (fallback)
                    → beep 880 Hz
```

Status hanya bisa dimajukan oleh **dapur/owner**; customer tidak bisa membatalkan.
