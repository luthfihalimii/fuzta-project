# Kontrak API Customer — Pizza Fuzta

Dokumen ini adalah kontrak REST untuk developer frontend (website/aplikasi customer). Spesifikasi mesin tersedia di [`openapi.yaml`](openapi.yaml) (OpenAPI 3.0). Route katalog & checkout tamu publik (tanpa autentikasi); endpoint akun customer (`/me*`, `/auth/logout`) menuntut token bearer (lihat **Autentikasi customer** di bawah). Sumber kebenaran perilaku = kode (`routes/api.php` + modul `app/Modules`); bila dokumen ini dan kode berbeda, kode yang benar.

## Perilaku Android saat koneksi terputus

Android boleh menyimpan respons katalog publik terakhir untuk cabang yang sesuai. Data tersimpan tidak menggantikan validasi cabang dan perhitungan harga oleh server. Jika respons checkout hilang, pemulihan oleh pelanggan menggunakan akun, isi permintaan dan `Idempotency-Key` awal.

## Dasar

- **Base URL:** `https://<domain>/api/v1` (produksi) atau `http://127.0.0.1:8000/api/v1` (dev). Semua path di bawah ditulis relatif base URL.
- **Format:** JSON (`Content-Type: application/json`).
- **Uang:** integer IDR (satuan rupiah). `15000` = Rp 15.000. Tarif Biteship yang desimal dibulatkan ke integer saat di-quote.
- **Server otoritatif:** harga, ongkir, dan total selalu dihitung ulang di server. Nilai harga/ongkir/total yang dikirim client diabaikan; yang diproses hanyalah pilihan produk/varian/opsi + kurir.
- **CORS:** origin yang diizinkan diatur oleh env `CORS_ALLOWED_ORIGINS`; default dev hanya `localhost`, produksi wajib diisi domain frontend (jangan `*`).

### Autentikasi customer

Endpoint akun (`/auth/logout`, `/me`, `/me/orders`, `/me/addresses`) menuntut token bearer dari `POST /auth/register` atau `POST /auth/login`:

```
Authorization: Bearer <token>
```

Aturan token:

- Opaque, 40 karakter; dikembalikan server **sekali** di respons. DB menyimpan hash SHA-256-nya saja.
- Berlaku **30 hari** dari penerbitan (lihat `expires_at` di respons).
- Setiap register/login menerbitkan token baru; token lama tetap valid sampai kedaluwarsa.
- `POST /auth/logout` mencabut **token yang dipakai saja**; token lain customer yang sama tetap valid.
- Simpan token dengan aman di sisi client; **jangan pernah di-log**.

`POST /checkout/quote` dan `POST /orders` **opsional** autentikasi: guest tetap bisa checkout; bila header `Authorization` dikirim, bearer harus valid (`401` bila tidak), dan bearer valid menghubungkan order ke akun (lihat `## 9. Akun customer`).

### Format error

Semua error memakai format standar Laravel:

```json
{
    "message": "Pesan ringkas.",
    "errors": {
        "customer_phone": [
            "Format nomor HP tidak valid (contoh: 081234567890)."
        ]
    }
}
```

`errors` hanya ada jika validasi menolak; selain itu cukup `message`.

### Status HTTP

| Kode  | Arti                                                                                                                                                                                                                                                       |
| ----- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `200` | Sukses (juga untuk replay `Idempotency-Key` yang sudah pernah dipakai).                                                                                                                                                                                    |
| `201` | Order baru berhasil dibuat.                                                                                                                                                                                                                                |
| `401` | Token bearer hilang/tidak valid/kedaluwarsa/tercabut, atau akun customer nonaktif (di `/me*`, `/auth/logout`, dan `POST /checkout/quote`/`POST /orders` bila bearer dikirim). Pesan: `Silakan masuk terlebih dahulu.`                                      |
| `404` | Resource tidak ditemukan (token order tidak dikenal, dsb.)                                                                                                                                                                                                 |
| `409` | `Idempotency-Key` sudah dipakai pemilik lain (customer lain, atau guest vs customer). Pesan: `Kunci idempotensi sudah dipakai.` — tidak ada order yang dibuat maupun diubah.                                                                               |
| `422` | Validasi / aturan bisnis gagal (cabang tutup, produk tidak tersedia, kurir tak cocok, area tak dikenali, `Idempotency-Key` kosong, dsb.).                                                                                                                  |
| `429` | Rate limit terlampaui.                                                                                                                                                                                                                                     |
| `502` | Provider upstream (Biteship/DOKU) tidak tersedia (down/http client menolak=miskonfigurasi sisi kita). Tampilkan "layanan sedang tidak tersedia, coba lagi nanti"; untuk `/orders`, retry dengan `Idempotency-Key` yang sama — order lama tidak akan dobel. |
| `500` | Error internal server (hanya webhook: provider akan retry).                                                                                                                                                                                                |

### Rate limit

| Limiter                   | Batas                         | Berlaku untuk                                                                                                                          |
| ------------------------- | ----------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `customer-public`         | 60 request/menit per IP       | `GET /branches`, `GET /products`, `GET /delivery/areas`, `GET /orders/{token}`                                                         |
| `customer-checkout`       | 10 request/menit per IP       | `POST /checkout/quote`, `POST /orders`                                                                                                 |
| `customer-auth`           | 5 request/menit per IP        | `POST /auth/register`, `POST /auth/login`, `POST /auth/forgot-password` (berbagi satu bucket)                                          |
| `customer-password-reset` | 10 request/menit per IP       | `POST /auth/reset-password`                                                                                                            |
| `customer-me`             | 60 request/menit per customer | `POST /auth/logout`, `GET/PATCH /me`, `GET /me/orders`, `GET/POST /me/addresses`, `PATCH/DELETE /me/addresses/{id}` (fallback: per IP) |

Webhook tidak di-throttle (verifikasi signature adalah gerbangnya).

### Daftar endpoint

| Method | Path                     | Keterangan                                                                                                           |
| ------ | ------------------------ | -------------------------------------------------------------------------------------------------------------------- |
| GET    | `/branches`              | Cabang aktif (jam buka & status buka hari ini).                                                                      |
| GET    | `/products?branch_id=`   | Menu cabang: kategori, varian, opsi (modifier).                                                                      |
| GET    | `/delivery/areas?query=` | Pencarian area Biteship (untuk memilih alamat pengiriman).                                                           |
| POST   | `/checkout/quote`        | Perkiraan ongkir + opsi kurir untuk keranjang. Auth opsional (lihat **Autentikasi customer**).                       |
| POST   | `/orders`                | Buat order customer + invoice DOKU (header `Idempotency-Key` wajib). Auth opsional (lihat **Autentikasi customer**). |
| GET    | `/orders/{token}`        | Cek status order customer via token (tanpa auth).                                                                    |
| POST   | `/auth/register`         | Daftar akun customer + terbitkan token (bagian `## 9`).                                                              |
| POST   | `/auth/login`            | Login + terbitkan token (bagian `## 9`).                                                                             |
| POST   | `/auth/forgot-password`  | Kirim kode OTP reset password ke email (respons generik `202`).                                                      |
| POST   | `/auth/reset-password`   | Reset password dengan OTP email; mencabut semua token customer.                                                      |
| POST   | `/auth/logout`           | **Bearer** — cabut token yang dipakai → 204.                                                                         |
| GET    | `/me`                    | **Bearer** — profil customer.                                                                                        |
| PATCH  | `/me`                    | **Bearer** — ubah nama profil.                                                                                       |
| GET    | `/me/orders`             | **Bearer** — riwayat order (10/halaman).                                                                             |
| GET    | `/me/addresses`          | **Bearer** — daftar alamat tersimpan.                                                                                |
| POST   | `/me/addresses`          | **Bearer** — tambah alamat tersimpan (maks 10).                                                                      |
| PATCH  | `/me/addresses/{id}`     | **Bearer** — ubah alamat (semantik PATCH).                                                                           |
| DELETE | `/me/addresses/{id}`     | **Bearer** — hapus alamat → 204.                                                                                     |
| POST   | `/me/devices`            | **Bearer** — daftarkan/refresh token FCM (idempoten).                                                                |
| DELETE | `/me/devices/{id}`       | **Bearer** — hapus device FCM → 204.                                                                                 |
| POST   | `/webhooks/doku`         | **Internal** — notifikasi pembayaran DOKU. Jangan dipanggil frontend.                                                |
| POST   | `/webhooks/biteship`     | **Internal** — update status pengiriman Biteship. Jangan dipanggil frontend.                                         |

Auth opsional pada `POST /checkout/quote` / `POST /orders`: tanpa token tetap jalan (guest). Bila ada token, harus valid (`401` bila tidak); bila valid, order terhubung ke akun dan kontak diambil dari profil.

---

## 1. `GET /branches`

Cabang aktif, diurutkan nama. `is_open` dihitung server dari jadwal efektif dalam `Asia/Jakarta`. Jam buka inklusif dan jam tutup eksklusif. `opens_at` dan `closes_at` memuat jam khusus pada tanggalnya. Jika tutup sepanjang hari, `is_closed_all_day` bernilai `true` dan `is_open` bernilai `false`. `supports_delivery` bernilai `true` bila area Biteship cabang, client ID dan secret DOKU sudah diisi. Ketersediaan kurir tetap diperiksa saat meminta ongkir dan membuat pesanan.

Respons `200`:

```json
{
    "branches": [
        {
            "id": 1,
            "code": "PF-01",
            "name": "Pizza Fuzta Kemang",
            "address": "Jl. Kemang Raya No. 1, Jakarta Selatan",
            "phone": "081234567890",
            "opens_at": "10:00",
            "closes_at": "22:00",
            "is_open": true,
            "is_closed_all_day": false,
            "supports_delivery": true
        }
    ]
}
```

## 2. `GET /products?branch_id={id}`

Katalog cabang: hanya produk aktif dan tersedia di cabang itu (pivot ketersediaan), diurutkan nama. `branch_id` wajib; cabang tidak ada/tidak aktif → `422`. Produk yang terdaftar tapi tidak aktif (atau tidak tersedia di cabang) tidak muncul.

Respons `200`:

```json
{
    "products": [
        {
            "id": 12,
            "name": "Pizza Margherita",
            "description": "Keju mozzarella, saus tomat, basil.",
            "category": { "id": 1, "name": "Pizza" },
            "base_price": 90000,
            "weight_grams": 750,
            "image_url": "https://.../margherita.jpg",
            "variants": [
                { "id": 1, "name": "S", "price": 90000 },
                { "id": 2, "name": "L", "price": 140000 }
            ],
            "modifier_groups": [
                {
                    "id": 3,
                    "name": "Topping tambahan",
                    "modifiers": [
                        { "id": 7, "name": "Nugget", "price_delta": 15000 },
                        { "id": 8, "name": "Keju ekstra", "price_delta": 20000 }
                    ]
                }
            ]
        }
    ]
}
```

Catatan:

- `price`/`base_price`/`price_delta` = integer IDR. Produk yang punya varian aktif: `variant_id` wajib saat checkout (`422` "Pilih varian produk ini."); harga satuan = harga varian (menggantikan `base_price`). Modifier ditambahkan sebagai `price_delta` per item.
- Stok tidak digaransi di sini; bila bahan habis saat pesanan diproses, dapur/owner batalkan (lihat bagian "Batasan" di bawah).

## 3. `GET /delivery/areas?query={teks}`

Proxy ke pencarian area Biteship (agar API key tidak bocor ke frontend). `query` wajib, string 2–100 karakter (mis. "Kemang"). Nilai yang dikirim Biteship diteruskan apa adanya (field bisa `null`).

Respons `200`:

```json
{
    "areas": [
        {
            "id": "IDJP10",
            "name": "Kemang",
            "city": "Jakarta Selatan",
            "province": "DKI Jakarta",
            "postal_code": "12730"
        }
    ]
}
```

`502` bila Biteship tak bisa dihubungi: `{"message": "Layanan pengiriman sedang tidak tersedia."}`.

## 4. `POST /checkout/quote`

Server menghitung `subtotal` dalam rupiah dari harga item dan pilihan tambahan sebelum ongkir. Perkiraan ongkir + daftar opsi kurir untuk sebuah keranjang. **Server me-quote ulang Biteship** dengan area asal cabang + area tujuan + berat item (`weight_grams` produk, fallback 500 g). Pickup tidak pernah memanggil Biteship.

Request:

```json
{
    "branch_id": 1,
    "fulfillment": "delivery",
    "destination_area_id": "IDJP10",
    "items": [
        { "product_id": 12, "variant_id": 1, "quantity": 1 },
        {
            "product_id": 15,
            "modifier_ids": [7, 8],
            "quantity": 2,
            "note": "tanpa bawang"
        }
    ]
}
```

Field:

| Field                 | Aturan                                                                                                                                                                                        |
| --------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `branch_id`           | wajib, harus cabang aktif.                                                                                                                                                                    |
| `fulfillment`         | wajib, `pickup` atau `delivery`.                                                                                                                                                              |
| `destination_area_id` | wajib jika `delivery` (max 64); diabaikan untuk `pickup`.                                                                                                                                     |
| `items`               | 1–100 item; per item: `product_id` (wajib, produk aktif + tersedia di cabang itu), `variant_id` (opsi), `modifier_ids[]` (opsi, id yang distinct), `quantity` (1–99), `note` (opsi, max 255). |

Respons `200`:

```json
{
    "subtotal": 140000,
    "options": [
        {
            "courier_name": "Gojek",
            "courier_service": "Instant",
            "fee": 15000,
            "etd": "1 - 2 hours"
        },
        {
            "courier_name": "JNE",
            "courier_service": "Yes",
            "fee": 21000,
            "etd": "1 - 2 days"
        }
    ]
}
```

Untuk `pickup` selalu satu opsi tetap (tanpa panggilan Biteship):

```json
{
    "subtotal": 140000,
    "options": [
        {
            "courier_name": "Ambil sendiri",
            "courier_service": "pickup",
            "fee": 0,
            "etd": null
        }
    ]
}
```

Error: `422` — "Cabang tidak aktif." / "Cabang ini tidak melayani pengiriman." / "Alamat pengiriman tidak dikenali." (Biteship menolak area, 4xx dari provider) / "Tidak ada kurir untuk alamat ini." (rate list kosong); `502` bila Biteship tak terhubung / 401/403/429/5xx dari provider.

## 5. `POST /orders`

Buat order customer (tamu: nama + HP) + invoice DOKU. **Header `Idempotency-Key` wajib** (lihat aturan di bawah).

Website menyimpan informasi pemulihan dan membuka halaman status pesanan sebelum meneruskan pelanggan ke invoice HTTPS yang masih berlaku. Pelanggan dapat kembali ke halaman status untuk memantau pesanan. Tombol pemulihan tetap memakai payload dan kunci idempotensi semula.

### Aturan `Idempotency-Key`

- Header `Idempotency-Key`, string non-kosong, maks 100 karakter. Kosong/terlalu panjang → `422`.
- Kunci unik per `(branch_id, idempotency_key)` — **bukan global**: key yang sama di cabang berbeda membuat order berbeda (legal).
- Request pertama dengan key baru → `201` + order baru.
- Replay oleh pemilik yang sama dengan key, cabang, dan isi checkout yang sama mengembalikan order awal. Harga dan ongkir untuk order tersebut tetap. Jika pemilik atau isi checkout berbeda, server mengembalikan `409` tanpa token order.
- Order yang tercatat sebelum fingerprint diperkenalkan masih dapat dipulihkan oleh pemiliknya. Server tidak memiliki fingerprint asli untuk memverifikasi isi request lama.
- Respons `502` dengan `token` berarti order sudah tercatat. Buka status order dan coba lagi dengan key serta payload awal. DOKU memakai Request ID yang sama jika hasil penerbitan sebelumnya belum pasti. Jika waktu invoice sudah lewat, tim operasional perlu memeriksa referensinya sebelum tindak lanjut.
- Buat satu UUID per checkout dan simpan bersama snapshot request selama pemulihan. Jangan kirim perubahan keranjang sebagai replay.

Request:

```json
{
    "branch_id": 1,
    "fulfillment": "delivery",
    "customer_name": "Budi Santoso",
    "customer_phone": "081234567890",
    "note": "Pickup Sabtu",
    "delivery_address": "Jl. Kemang Raya No. 10, Jakarta Selatan",
    "delivery_area_id": "IDJP10",
    "courier_name": "Gojek",
    "courier_service": "Instant",
    "items": [
        { "product_id": 12, "variant_id": 1, "quantity": 1 },
        { "product_id": 15, "modifier_ids": [7], "quantity": 2 }
    ]
}
```

Field:

| Field                              | Aturan                                                                                  |
| ---------------------------------- | --------------------------------------------------------------------------------------- |
| `branch_id`                        | wajib, cabang harus aktif **dan sedang buka** ("Cabang sedang tutup." → `422`).         |
| `fulfillment`                      | `pickup` atau `delivery`.                                                               |
| `customer_name`                    | wajib, max 255.                                                                         |
| `customer_phone`                   | wajib, format `08xxxxxxxxxx` (regex `^08[0-9]{8,13}$`).                                 |
| `note`                             | opsional, max 500.                                                                      |
| `delivery_address`                 | wajib jika `delivery`, max 500.                                                         |
| `delivery_area_id`                 | wajib jika `delivery` (hasil dari `/delivery/areas`).                                   |
| `courier_name` + `courier_service` | wajib jika `delivery`; pasangan persis harus ada di opsi yang terakhir di-quote server. |
| `items`                            | sama seperti `/checkout/quote`.                                                         |

Catatan penting:

- Ongkir **tidak perlu dan tidak boleh** dikirim client; server me-quote ulang saat request (fee hasil quote terakhir yang dipakai). `courier_name`/`courier_service` yang tidak cocok dengan opsi server → `422` "Kurir atau layanan tidak tersedia untuk alamat ini."
- Total = `subtotal + delivery_fee` (integer), dihitung server.
- Order dibuat dengan `payment_status = unpaid`, `status = queued`; untuk `pickup` channel disimpan `takeaway`, untuk `delivery` `delivery`.
- Tanpa kredensial DOKU, permintaan ongkir dan pesanan delivery baru menghasilkan `422` pada `fulfillment` sebelum reservasi stok. Replay diperiksa lebih dahulu. Delivery tidak bisa dilunasi melalui POS.
- Pickup tanpa DOKU mengembalikan `pay_at_counter: true`, `payment_url: null` dan `payment_status: unpaid`. Pelanggan menyebut nomor pesanan di kasir sebelum batas `DOKU_PAYMENT_DUE_MINUTES` sejak pembuatan.
- Jika DOKU dikonfigurasi, invoice dibuat otomatis (QRIS). `FAILED`/`EXPIRED` dari DOKU **tidak** menandai order gagal — hanya webhook `SUCCESS` yang melunasi; order unpaid yang lewat jatuh tempo dibatalkan oleh scheduler (`orders:expire-unpaid`, tiap 10 menit).

Respons `201` (baru) / `200` (replay key):

```json
{
    "order": {
        "order_number": "PF-PF-01-20261101-0001",
        "branch_id": 1,
        "token": "6f1e2a84-9b7c-4d1e-8f2a-1c9b3d5e7f10",
        "channel": "delivery",
        "status": "queued",
        "payment_status": "unpaid",
        "subtotal": 140000,
        "delivery_fee": 15000,
        "total": 155000,
        "customer_name": "Budi Santoso",
        "customer_phone": "081234567890",
        "note": null,
        "delivery_address": "Jl. Kemang Raya No. 10, Jakarta Selatan",
        "courier_name": "Gojek",
        "courier_service": "Instant",
        "delivery_status": null,
        "tracking_url": null,
        "created_at": "2026-11-01T12:00:00+07:00",
        "items": [
            {
                "product_name": "Pizza Margherita",
                "variant_name": "S",
                "quantity": 1,
                "unit_price": 110000,
                "line_total": 110000,
                "note": null,
                "modifiers": [
                    { "modifier_name": "Keju ekstra", "price_delta": 20000 }
                ]
            },
            {
                "product_name": "Soft Drink 330ml",
                "variant_name": null,
                "quantity": 2,
                "unit_price": 15000,
                "line_total": 30000,
                "note": "iceless",
                "modifiers": []
            }
        ]
    },
    "token": "6f1e2a84-9b7c-4d1e-8f2a-1c9b3d5e7f10",
    "payment_url": "https://checkout.doku.com/checkout-link-v2/XXXX",
    "payment_expires_at": "2026-11-01T12:30:00+07:00"
}
```

- `token` = `public_token` order. Frontend menyimpannya (mis. di sesi keranjang) dan memakainya di `GET /orders/{token}`. Token = akses baca order — jangan tampilkan ke publik di luar layar status milik customer.
- `payment_url` = halaman bayar DOKU (redirect customer). `payment_expires_at` = batas bayar (default 30 menit, env `DOKU_PAYMENT_DUE_MINUTES`).
- Setelah aplikasi melihat invoice kedaluwarsa, server memeriksa referensi invoice lama ke DOKU. Hasil `SUCCESS` dengan nominal yang cocok melunasi pesanan tanpa menerbitkan invoice pengganti. Hasil `EXPIRED` membuka penerbitan referensi baru. Hasil lain atau pemeriksaan yang gagal mengembalikan `502` dengan token pesanan untuk pemulihan.
- Server mencatat referensi setiap percobaan penerbitan dan mengenali callback lama setelah penerbitan ulang. Penerimaan dari invoice berbeda setelah pesanan lunas masuk rekonsiliasi, tanpa memperbarui status order untuk kedua kalinya.
- Bila DOKU down saat itu → `502`:

```json
{
    "message": "Pembayaran online sedang tidak tersedia. Coba lagi dengan Idempotency-Key yang sama.",
    "token": "6f1e2a84-9b7c-4d1e-8f2a-1c9b3d5e7f10"
}
```

Order sudah tersimpan (unpaid); retry dengan key yang sama akan mengembalikan order yang sama.

## 6. `GET /orders/{token}`

Cek status order untuk customer, pakai token dari respons create order. Tanpa auth. Token acak (uuid) — tidak bisa ditebak/di-enum.

Respons `200`:

```json
{
    "order": { "...": "sama bentuk dengan respons /orders (field order)" }
}
```

Payload adalah bentuk **customer-safe**: tidak memuat `placed_by_id`, `shift_id`, `idempotency_key`, `biteship_order_id`, atau id order internal. `404` bila token tak dikenal (JSON `{"message": "..."}`) — jangan perlakukan sebagai error auth.

## 7. `POST /webhooks/doku` — internal

**Jangan dipanggil frontend.** DOKU mem-post notifikasi ke URL ini (harus terdaftar di dashboard DOKU, path = `DOKU_NOTIFICATION_PATH`, default `/api/v1/webhooks/doku`).

- Verifikasi: header `Signature` (`HMACSHA256=...`) dihitung ulang dari `Client-Id`, `Request-Id`, `Request-Timestamp`, `Request-Target`, `Digest` (SHA-256 base64 body) dengan `DOKU_SECRET_KEY`; `hash_equals`. Gagal → `403` tanpa efek.
- `body` (ringkas): `transaction.status`, `order.invoice_number`, `order.amount`.
- Perilaku: `SUCCESS` + nominal = total order → pesanan dilunasi (idempotent; replay aman → `200`). Nominal tidak cocok / invoice tak dikenal → `422`. `FAILED`/`EXPIRED`/lainnya → `200` tanpa efek (hanya `SUCCESS` yang melunasi — customer boleh mencoba channel lain). Error DB → `500` (DOKU retry sampai 6x).

## 8. `POST /webhooks/biteship` — internal

**Jangan dipanggil frontend.** Biteship mengirim event (`order.status`, `order.waybill_id`, dsb.) ke URL ini (dashboard Biteship → Integrations → Webhook).

- Verifikasi: satu header custom. **Nama header = env `BITESHIP_WEBHOOK_KEY`** (default `X-Biteship-Signature`), **isi header = env `BITESHIP_WEBHOOK_SECRET`**; dibanding `hash_equals`. Salah/hilang/secret kosong di server → `403` tanpa efek. Saat membuat webhook di dashboard, isi field _header name_ dan _header value_ dengan kedua nilai yang sama persis.
- `body` membawa `order_id` (= `biteship_order_id`) + opsional `status`, `courier_waybill_id`.
- Perilaku: `order_id` tak dikenal → `404`; payload tanpa `order_id` → `422`; event valid → `200` (event boleh diulang Biteship; handler idempotent). `status` yang dikenal disimpan ke `delivery_status`; `courier_waybill_id` → `tracking_url` (`https://track.biteship.com/{waybill}`); `delivered` → order selesai (`completed`).

## 9. Akun customer

Customer masuk dengan nomor HP + password. Reset password mandiri memakai kode OTP 6 digit yang dikirim ke **email** customer (provider Mailketing). Aturan token diringkas di **Autentikasi customer** di atas.

Semua endpoint ber-bearer mengembalikan `401` `{"message": "Silakan masuk terlebih dahulu."}` bila token hilang/tidak valid/kedaluwarsa/tercabut, atau akun customer tidak aktif.

### `POST /auth/register`

Publik (limiter `customer-auth`). Registration + penerbitan token dalam satu request.

Request:

```json
{
    "name": "Budi Santoso",
    "email": "budi@example.com",
    "phone": "081234567890",
    "password": "rahasia123"
}
```

Field:

| Field      | Aturan                                                                                                                                                        |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `name`     | wajib, string, max 255.                                                                                                                                       |
| `email`    | wajib, format email valid, max 255, unik; server menormalisasi ke huruf kecil. Dipakai untuk reset password.                                                  |
| `phone`    | wajib; menerima `08…`, `62…`, `+62…`, spasi/tanda hubung; server menormalisasi ke `08…` **sebelum** validasi (regex `^08\d{8,12}$`). Tersimpan sebagai `08…`. |
| `password` | wajib, minimal 8 karakter (kurang → `422` `Password minimal 8 karakter.`). Tidak pernah dikembalikan atau di-log.                                             |

Nomor sudah terdaftar → `422` pada `phone`: `Nomor HP sudah terdaftar.` Email sudah terdaftar → `422` pada `email`: `Email sudah terdaftar.`

Respons `201`:

```json
{
    "customer": {
        "id": 7,
        "name": "Budi Santoso",
        "phone": "081234567890",
        "email": "budi@example.com",
        "created_at": "2026-11-01T12:00:00+07:00"
    },
    "token": "vJ8kQ2pXwN4mR6tYzL0cB7dFgH3sA9eK1uWqP5oDx",
    "expires_at": "2026-12-01T12:00:00+07:00"
}
```

`token` (40 char) hanya muncul sekali di respons. `expires_at` = diterbitkan + 30 hari.

### `POST /auth/login`

Publik (limiter sama, berbagi bucket dengan register). Request: `{ "phone": "081234567890", "password": "rahasia123" }` (normalisasi HP sama seperti register).

- Sukses → `200`, bentuk sama seperti respons register (**token baru diterbitkan** setiap login; token lama tetap valid sampai kedaluwarsa).
- Password salah **atau** nomor tak dikenal → `422` pada `phone`: `Nomor HP atau password salah.` (pesan sengaja sama untuk keduanya).
- Password benar tapi akun tidak aktif → `422` pada `phone`: `Akun tidak aktif.`

### `POST /auth/forgot-password`

Publik (limiter `customer-auth`). Request:

```json
{ "email": "budi@example.com" }
```

- Selalu `202` dengan pesan sama, baik email terdaftar maupun tidak:
  `{ "message": "Jika email terdaftar, kode reset sudah dikirim." }`
  Ini mencegah enumerasi akun.
- Bila email terdaftar dan akun aktif: kode OTP 6 digit dibuat (berlaku 10 menit) dan dikirim ke email lewat Mailketing.
- Kirim ulang dalam 60 detik untuk akun yang sama tidak mengirim email baru (tetap `202`).
- Format email tidak valid → `422` pada `email`.
- Web pelanggan menyediakan alur ini di `/reset-password`. Akun lama tanpa email diarahkan ke nomor cabang publik dari `GET /api/v1/branches` untuk verifikasi manual. Pengujian lokal dapat menggunakan fixture OTP pada database terisolasi. Pengiriman email nyata membutuhkan Mailketing yang dikonfigurasi.

### `POST /auth/reset-password`

Publik (limiter `customer-password-reset`). Request:

```json
{
    "email": "budi@example.com",
    "code": "123456",
    "password": "passwordbaru123",
    "password_confirmation": "passwordbaru123"
}
```

Field: `email` wajib; `code` wajib 6 digit; `password` wajib minimal 8 karakter + `password_confirmation` harus sama.

- Sukses → `200` `{ "message": "Password berhasil diubah. Silakan masuk kembali." }`.
- Password diganti, kode dihapus, dan **semua token bearer customer dicabut** — semua perangkat harus login ulang.
- Kode salah/kedaluwarsa/tidak ada, atau email tak dikenal → `422` pada `code` dengan pesan sama:
  `Kode reset tidak valid atau sudah kedaluwarsa.` (tidak membocorkan apakah email terdaftar).
- Kode hangus setelah 5 percobaan salah.

### `POST /auth/logout` — bearer

Tanpa body. Mencabut **token yang dipakai request ini saja**; token lain milik customer yang sama tetap valid. Respons `204` (tanpa body). Token yang sudah dicabut → `401`.

### `GET /me` — bearer

Respons `200`:

```json
{
    "customer": {
        "id": 7,
        "name": "Budi Santoso",
        "phone": "081234567890",
        "email": "budi@example.com",
        "created_at": "2026-11-01T12:00:00+07:00",
        "addresses_count": 2
    }
}
```

### `PATCH /me` — bearer

Hanya `name` yang diterima (wajib, max 255); field lain di body diabaikan. **Nomor HP tidak bisa diubah via API.** Respons `200` = bentuk `GET /me`.

### `GET /me/orders` — bearer

```
GET /me/orders?page=2
```

Respons `200`:

```json
{
    "orders": [
        {
            "order_number": "PF-PF-01-20261101-0001",
            "token": "6f1e2a84-9b7c-4d1e-8f2a-1c9b3d5e7f10",
            "created_at": "2026-11-01T12:00:00+07:00",
            "channel": "delivery",
            "status": "queued",
            "payment_status": "unpaid",
            "delivery_status": null,
            "total": 155000
        }
    ],
    "meta": {
        "current_page": 2,
        "last_page": 4,
        "per_page": 10,
        "total": 33
    }
}
```

- 10/halaman, order terbaru dulu.
- Hanya order yang dibuat **sambil login** ke akun ini. Order tamu (termasuk yang nomor HP-nya sama) tidak pernah muncul dan tidak pernah diklaim.
- `token` di tiap baris bisa dipakai di `GET /orders/{token}` untuk detail lengkap order.

### Alamat tersimpan `/me/addresses` — bearer

Setiap operasi mengembalikan `404` untuk id alamat milik customer lain (tidak ada bocoran keberadaan).

Field:

| Field            | Aturan                                                        |
| ---------------- | ------------------------------------------------------------- |
| `label`          | wajib (`POST`), max 40.                                       |
| `recipient_name` | wajib (`POST`), max 255.                                      |
| `phone`          | wajib (`POST`), format `08…` (normalisasi sama seperti akun). |
| `address`        | wajib (`POST`), max 500.                                      |
| `area_id`        | wajib (`POST`), max 64 (hasil `GET /delivery/areas`).         |
| `notes`          | opsional, max 500.                                            |
| `is_default`     | `POST` opsional boolean; `PATCH` opsional boolean.            |

`GET /me/addresses` → `200`, diurutkan default dulu, lalu lama dulu:

```json
{
    "addresses": [
        {
            "id": 3,
            "label": "Rumah",
            "recipient_name": "Budi Santoso",
            "phone": "081234567890",
            "address": "Jl. Kemang Raya No. 10, Jakarta Selatan",
            "area_id": "IDJP10",
            "notes": "Beli di depan, ada gerbang",
            "is_default": true
        }
    ]
}
```

`POST /me/addresses` → `201` `{ "address": { "...": "field di atas + id" } }`:

- Alamat pertama otomatis menjadi default.
- Penambahan berikutnya: `is_default: true` memindah default (default lama jadi `false`) — maksimal satu default.
- Maksimal 10 alamat per customer → `422` pada `addresses`: `Maksimal 10 alamat tersimpan.`

`PATCH /me/addresses/{id}` → `200` bentuk `{ "address": { ... } }`:

- Semantik PATCH: hanya field yang dikirim yang divalidasi dan ditulis.
- `is_default: false` pada alamat yang sedang default → `422` pada `is_default`: `Pilih alamat default lain sebelum menonaktifkan alamat ini.`
- `is_default: true` = memindah default ke alamat ini.

`DELETE /me/addresses/{id}` → `204`:

- Default yang dihapus → alamat terlama dari sisa menjadi default (bila masih ada).

Website mengisi alamat default saat pelanggan yang sudah masuk memilih pengiriman. `POST /orders` tetap memerlukan `delivery_address`, `delivery_area_id`, dan layanan kurir.

### Device FCM `/me/devices` — bearer

Token FCM terikat pada sesi yang mendaftarkannya dan dihapus saat sesi dicabut. Server mengirim perubahan status pesanan, pengiriman dan pembayaran jika FCM tersedia. Status order tetap bisa diambil lewat API; push bukan satu-satunya sumber kebenaran.

Field:

| Field      | Aturan                                                     |
| ---------- | ---------------------------------------------------------- |
| `token`    | wajib, string max 512; token registrasi FCM dari Firebase. |
| `platform` | wajib, `android` atau `ios`.                               |

`POST /me/devices` → `200`:

```json
{
    "device": {
        "id": 7,
        "platform": "android",
        "last_seen_at": "2026-11-07T12:00:00+07:00"
    }
}
```

- Idempoten: token yang sama memperbarui baris yang ada, bukan menambah duplikat.
- Token yang sama dipakai akun lain (perangkat berganti akun) dipindahkan ke akun yang sedang login, sehingga notifikasi tidak lintas akun.
- `token` tidak pernah dikembalikan di respons.

`DELETE /me/devices/{id}` → `204`; id milik customer lain → `404`.

### Pusat notifikasi dan pelacakan Android

Semua endpoint ini memerlukan bearer aktif. Akses data akun lain menghasilkan `404`. Server mencatat satu notifikasi per pesanan dan jenis kejadian setelah transaksi berhasil. Jenis yang didukung meliputi `accepted`, `preparing`, `ready`, `shipping`, `completed`, `cancelled`, `paid`, `failed` dan `expired`. Percobaan pembayaran gagal atau kedaluwarsa tidak mengubah status pembayaran.

- `GET /me/notifications?page=1` mengembalikan `unread`, ringkasan pesanan aktif terbaru `active` atau null, `last_page` dan maksimal 20 `notifications` berisi `id`, `title`, `order_number`, `read` dan `created_at`.
- `PATCH /me/notifications/{id}` menandai sudah dibaca secara idempoten dan mengembalikan `token` pesanan. Push Android membawa `alert_id` untuk langkah ini.
- `GET /me/orders/{token}` memberikan `order`, `payment_url` dan `payment_expires_at`. Aplikasi hanya membuka invoice HTTPS yang belum kedaluwarsa.
- `POST /me/broadcasting/auth` menerima `socket_id` dan `channel_name` berupa `private-customer.{id}`. Server mengembalikan `auth` untuk Reverb, `403` untuk kanal lain atau `503` jika Reverb belum aktif. Event `inbox.changed` hanya meminta aplikasi mengambil ulang data.

### Checkout dengan bearer

`POST /checkout/quote` dan `POST /orders` menerima `Authorization: Bearer` opsional:

- Tanpa token → jalur guest tak berubah (`customer_name`/`customer_phone` dari body).
- Token tidak valid/kedaluwarsa/tercabut → `401` (ditolak di middleware; request tidak diproses).
- Token valid:
    - `customer_name` & `customer_phone` diambil dari **profil**; nilai di body **diabaikan** (boleh tidak dikirim).
    - `customer_id` **tidak pernah** dipercaya dari body — server menetapkan dari token saja.
    - Order tercatat `customer_id` = akun, sehingga muncul di `GET /me/orders`.
    - Aturan `Idempotency-Key` (bagian 5) tetap, dengan **tambahan**: replay key yang sudah dipakai pemilik berbeda (customer lain, atau guest vs customer) → `409`: `Kunci idempotensi sudah dipakai.` — tidak ada order yang dibuat, order lama tidak disentuh. Replay pemilik sama tetap `200` (order yang sama, aturan DOKU-502 tetap berlaku).
    - Order customer tetap dibatalkan `orders:expire-unpaid` bila melewati jatuh tempo, sama seperti order tamu.

### Batasan

- Reset password mandiri lewat OTP email; belum ada verifikasi nomor HP/email saat pendaftaran (P1).
- Order tamu lama tidak pernah dihubungkan ke akun, walau nomor HP sama.
- Profil hanya bisa mengubah `name`; nomor HP akun tetap seperti saat daftar.

---

## Status (nilai string)

### `status` order

| Nilai       | Label      |
| ----------- | ---------- |
| `queued`    | Antrian    |
| `accepted`  | Diterima   |
| `preparing` | Disiapkan  |
| `ready`     | Siap       |
| `completed` | Selesai    |
| `cancelled` | Dibatalkan |

Online order baru selalu masuk `queued`; dapur hanya memproses yang sudah `paid`. `delivered` (webhook Biteship) langsung memindahkan ke `completed` bila graf status mengizinkan.

### `payment_status`

| Nilai     | Label               | Catatan                                                                            |
| --------- | ------------------- | ---------------------------------------------------------------------------------- |
| `unpaid`  | Belum dibayar       | Status baru; dibatalkan scheduler bila lewat jatuh tempo.                          |
| `pending` | Menunggu pembayaran | Invoice DOKU sudah dibuat, menunggu customer bayar.                                |
| `paid`    | Lunas               | Hanya via webhook DOKU `SUCCESS` (order online tak bisa dilunasi dari POS).        |
| `voided`  | Dibatalkan          | (jalur POS; order online tak di-void otomatis — refund manual via dashboard DOKU.) |

### `channel`

| Nilai      | Arti                               |
| ---------- | ---------------------------------- |
| `takeaway` | Checkout `fulfillment = pickup`.   |
| `delivery` | Checkout `fulfillment = delivery`. |

### `delivery_status`

| Nilai                                                                | Arti                                                                            |
| -------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| `null`                                                               | Belum dibuat shipment (pickup, atau delivery yang belum `ready`/belum dibayar). |
| `requested`                                                          | Order kurir Biteship baru dibuat (job run setelah order `ready`).               |
| `failed`                                                             | Pembukaan order kurir Biteship gagal (owner bisa retry manual dari admin).      |
| `picked`, `dropping_off`, `delivered`, `cancelled`, `returned`, dsb. | Status kurir dari event Biteship (disimpan apa adanya, huruf kecil).            |
| `unknown`                                                            | Status tidak dikenali.                                                          |

### `courier` (hanya delivery)

`courier_name`/`courier_service` = pasangan kurir yang dipilih (dari opsi quote), contoh `Gojek`/`Instant`. Orders pickup: keduanya `null`. `tracking_url` diisi setelah waybill tersedia.

## Alur delivery (siapa melakukan apa)

1. Frontend panggil `/branches` → cabang dengan `supports_delivery: true` menawarkan delivery.
2. Customer isi alamat → frontend panggil `/delivery/areas?query=...` → customer pilih area → simpan `areas[].id` sebagai `delivery_area_id`.
3. Frontend panggil `/checkout/quote` dengan `destination_area_id` → tampilkan daftar opsi kurir + `fee` + `etd`.
4. Customer pilih pasangan `courier_name` + `courier_service` **persis** dari opsi (fee di layar hanya info; **fee resmi dari server** saat create).
5. Frontend panggil `/orders` dengan `Idempotency-Key` (UUID baru per checkout) + pilihan kurir + `delivery_address` + `delivery_area_id`.
6. Server me-quote ulang Biteship; bila pasangan kurir client tak ada di opsi hasil quote terakhir → `422`. Total = subtotal + fee server.
7. Untuk pickup dengan `pay_at_counter: true`, arahkan pelanggan ke kasir. Jika ada invoice, redirect customer ke `payment_url` (bayar QRIS lewat DOKU). Setelah `payment_status` menjadi `paid`, dapur memproses; saat order `ready`, shipment Biteship dibuat otomatis (asinkron via queue).
8. Status & tracking diketahui customer via polling `GET /orders/{token}` (`delivery_status`, `tracking_url`).

## Batasan yang perlu diketahui frontend

- Stok tidak dijamin: bahan bisa habis setelah browse; pesanan bisa dibatalkan dapur (status `cancelled`) dan refund manual via DOKU.
- Service instan (Gojek/Grab) membutuhkan koordinat asal/tujuan yang **tidak** dikirim aplikasi ini (cukup area id Biteship); bila provider menolak service instan untuk wilayah tertentu, opsi itu tidak akan muncul di quote/checkout — ops/owner akan memverifikasi saat pilot.
- Katalog tidak memuat sisa stok; `weight_grams` produk dipakai untuk menghitung berat pengiriman (fallback 500 g bila belum diisi).
- Order online tak bisa dibatalkan customer; pembatalan/refund via kasir/owner + dashboard DOKU.

### `GET /me/orders/{token}/reorder?branch_id={id}`

Pratinjau pesanan ulang memakai bearer akun pemilik pesanan. API mengembalikan `branch`, `original_branch`, dan `items`. Tiap item memuat nama dan harga satuan sebelumnya. `current` memuat item dan harga terkini, atau `null` dengan `unavailable_reason`. Cabang harus aktif. Token yang tidak terlihat oleh akun menghasilkan `404`. Pratinjau tidak menulis pesanan. Pelanggan mengonfirmasi penambahan item ke keranjang dan melanjutkan checkout biasa.

Checkout web mengembalikan `422` dengan `errors.branch_id` saat cabang tidak menerima pesanan baru. Replay permintaan yang sudah tercatat masih dapat mengembalikan pesanan lama.

## Rute internal staf

- `PUT /admin/branches/{branch}/schedule` menyimpan jadwal untuk satu cabang dan tanggal dengan `date` (`YYYY-MM-DD`), `is_closed` (boolean) dan jam khusus `opens_at` serta `closes_at` (`HH:mm`) pada tanggal yang sama jika cabang buka. Owner dapat menghapus jadwal melalui `DELETE /admin/branches/{branch}/schedule/{schedule}`. Perubahan dicatat di audit.
- `POST /pos/orders` menghasilkan `422` dengan `errors.branch_id` untuk pesanan baru di cabang tutup. Pembayaran dan persiapan pesanan lama mengikuti aturan shift dan status yang berlaku.
- `GET /admin/shifts?view=performance` menampilkan metrik per kasir dan cabang untuk filter `from`, `to`, `branch`, dan `user`. Periode memakai tanggal buka shift dalam WIB. Refund yang selesai setelah shift penerima pembayaran ditutup tampil terpisah dari nominal lebih atau kurang saat penutupan.
- `GET /admin?branch={id}` khusus owner. Filter opsional memilih cabang aktif untuk penjualan. `trend` berisi omzet termasuk ongkir dan jumlah pesanan lunas yang tidak dibatalkan untuk 30 hari kalender sampai hari ini (Asia/Jakarta), termasuk hari kosong. `top_product` mengikuti jumlah produk terjual hari ini atau `null`. Filter grafik 7, 14, dan 30 hari diterapkan di browser. Stok, transfer, dan shift mencakup semua cabang.

- `GET /kitchen/orders?status=active` mengembalikan pesanan aktif yang sudah dibayar untuk cabang yang boleh diakses staf. Gunakan `status=completed` untuk riwayat terbaru. Perubahan status tetap melalui `PATCH /kitchen/orders/{order}/status`.
- Di layar dapur, status `accepted` dan `preparing` muncul di kolom Dimasak dengan tindakan terpisah. Nomor pendek hanya untuk tampilan. Pembaruan tetap memakai ID pesanan dan status dari server.
- `POST /admin/stock/ingredients` dapat menerima `opening_quantity` sebagai bilangan bulat positif. Jika diisi, sertakan `opening_branch_id` dan `opening_reason`. Permintaan khusus owner menyimpan bahan dan pengajuan saldo awal dalam satu transaksi. Saldo dan ledger `opening` baru ditulis saat pengajuan disetujui.
- `GET /admin/stock/movements?branch={id}&ingredient={id}` memfilter ledger per bahan pada cabang terpilih. Tanpa `ingredient`, halaman menampilkan ledger cabang seperti biasa.


### Pembelian, persetujuan, dan HPP

- `GET /admin/purchases/prices` membuka riwayat harga owner dengan filter `branch`, `ingredient`, `supplier`, `from`, dan `to`. Filter periode memakai tanggal penerimaan WIB. Pemasok nonaktif tetap terlihat. Harga satuan dasar memakai kuantitas pada ledger penerimaan terkait. Baris yang tidak memiliki bukti konversi tetap menampilkan harga asli.
- `POST /admin/purchases`, `POST /pos/purchases`, dan `POST /kitchen/purchases` mengajukan penerimaan langsung memakai kontrak penerimaan dan `idempotency_key` yang sama. Staf hanya dapat mengajukan untuk cabangnya. Saldo stok dan nota penerimaan dibuat saat owner menyetujui pengajuan.
- `POST /admin/stock/movements` mengajukan mutasi manual bertipe `opening`, `receipt`, atau `adjustment`. Formulir mengirim `idempotency_key`. Opname dan waste mengikuti jalur yang sudah ada.
- `GET /admin/approvals` dan `POST /admin/approvals/{approval}/approve` atau `/reject` hanya tersedia bagi owner. Penolakan membutuhkan alasan. Karena stok dan konversi bisa berubah selama antrean, persetujuan memvalidasi ulang pengajuan sebelum menulis mutasi.
- `GET /admin/purchase-orders` menampilkan daftar PO. Owner membuat draf dengan `POST /admin/purchase-orders`, membuka detail di `GET /admin/purchase-orders/{purchaseOrder}`, lalu menggunakan `POST` ke `/approve`, `/receive`, atau `/cancel` pada PO tersebut. Penerimaan sebagian hanya memakai kuantitas yang benar-benar diterima. Pembatalan mempertahankan dokumen dan stok dari penerimaan sebelumnya.
- Estimasi HPP di laporan penjualan owner memakai harga penerimaan yang sudah tercatat sebelum konsumsi, dalam satuan yang terbukti dari ledger. Jika bukti cakupan resep atau riwayat harga yang sesuai belum tersedia, laporan menandai biaya belum lengkap. Margin memakai pendapatan produk setelah diskon dan refund terkonfirmasi, tanpa ongkir dan pajak. Pembulatan dilakukan setelah agregasi.

## Laporan stok owner

- `GET /admin/reports/stock` dan `GET /admin/reports/stock.csv` memakai sesi owner dan filter opsional `branch`, `ingredient`, `from`, dan `to`. Tanggal berbentuk `YYYY-MM-DD`, inklusif dalam zona `Asia/Jakarta`, dengan periode default 30 hari sampai hari ini. Periode berlaku untuk bahan terbuang, selisih opname, dan riwayat mutasi. Saldo serta stok rendah menunjukkan kondisi saat ini. Ambang 0 masih menampilkan bahan yang habis di laporan. Email alert memakai ambang positif.
- CSV berisi saldo fisik, ringkasan, dan rincian bahan terbuang atau selisih opname beserta referensi sumbernya. Satuan diambil dari catatan terkait. Nama staf dan catatan bebas hanya ada pada layar yang relevan.

## Asisten AI pada dasbor owner

Endpoint web internal `POST /admin/ai` memakai sesi owner, CSRF, JSON, dan batas 10 permintaan per menit. Saat `AI_ENABLED=false`, panel disembunyikan dan endpoint mengembalikan 404. Peran selalu berasal dari sesi server. Permintaan dengan kolom `role` ditolak.

| Mode        | Masukan tambahan                                | Respons sukses                                                                        |
| ----------- | ----------------------------------------------- | ------------------------------------------------------------------------------------- |
| `chat`      | `message` sepanjang 1–2.000 karakter            | `{"answer":"..."}`                                                                    |
| `sentiment` | `message` berisi satu ulasan tanpa data pribadi | `{"answer":"Positif"}`, Netral atau Negatif                                           |
| `forecast`  | `branch` berupa ID cabang aktif                 | `days` berisi tujuh objek `date` (YYYY-MM-DD) dan `idr` (integer), mulai hari ini WIB |

Laravel menjawab “Berapa omzet hari ini?” dan “Omzet bulan ini” dari laporan semua cabang. Pertanyaan lain diteruskan satu per satu ke chatbot. Gunakan mode prediksi dengan pemilih cabang tersendiri. Laravel mengirim total penjualan per hari selama 30 hari penuh sampai kemarin, dengan aturan pembayaran dan pembatalan yang sama seperti laporan. Karah memerlukan riwayat yang menjangkau 28 hari, Medokan 7 hari. Cabang tanpa pemetaan unik atau riwayat yang cukup menghasilkan 422. Periksa juga 403 untuk akses staf, 429 untuk batas permintaan dan 503 untuk ketidaktersediaan layanan atau hasil yang tidak valid.

### Menjalankan layanan lokal

Gunakan Python 3.13 dengan dua virtual environment terpisah. Jalankan dari root di terminal masing-masing. Simpan tiga kunci acak berbeda (minimal 32 karakter, misalnya hasil `openssl rand -hex 32`) di lingkungan server. `CHATBOT_API_KEY` memberi hak customer. Samakan `CHATBOT_OWNER_KEY` pada Laravel dan chatbot. `CHATBOT_TELEGRAM_KEY` hanya diperlukan oleh bot Telegram dan API-nya. Jangan gunakan variabel VITE untuk kunci. Batasi akses layanan ke jaringan privat.

```bash
cd pizza-fuzta-chatbot
python3.13 -m venv .venv
.venv/bin/python -m pip install -r requirements.txt
.venv/bin/python -m uvicorn app.api:app --host 127.0.0.1 --port 8002
```

```bash
cd sentiment-analysis/deployment/sentiment_service
python3.13 -m venv .venv
.venv/bin/python -m pip install torch==2.14.1 --index-url https://download.pytorch.org/whl/cpu
.venv/bin/python -m pip install -r requirements.txt httpx==0.28.1
cp ../../artifacts/models/*.pt ../../artifacts/models/*.joblib artifacts/models/
(cd artifacts && sha256sum -c SHA256SUMS)
.venv/bin/python -m uvicorn main:app --host 127.0.0.1 --port 8001
```

Di Laravel, gunakan URL lokal dari `.env.example`, isi `AI_KARAH_CODE` dan `AI_MEDOKAN_CODE` dari kode cabang yang sudah dikonfirmasi, lalu set `AI_ENABLED=true`. Jalankan `php artisan config:clear` dan buka `/admin` sebagai owner. Uji “Berapa cabang?” dan ulasan “Pizzanya enak banget, kejunya melimpah!”. FAQ, omzet lokal, klasifikasi ulasan dan prediksi dasbor bisa berjalan tanpa provider eksternal. Pertanyaan bebas yang memakai LLM memerlukan konfigurasi provider serta sumber data analitik lama sesuai README chatbot. Jangan mengaktifkan provider untuk data bisnis atau pribadi tanpa persetujuan.

### Verifikasi

Jalankan `php artisan test --filter DashboardAiTest` dengan database tes Laravel. Job `ai` di `.github/workflows/tests.yml` menyediakan contoh perintah tes Python dan basis data PostgreSQL terpisah `pizza_fruzta_ai_test`. Tes forecasting menggunakan tabel sementara dan data sintetis. Tes tersebut memeriksa alur inferensi, bukan akurasi produksi. Sebelum rilis, ukur galat pada riwayat aktual yang tidak dipakai melatih model dan validasi kompatibilitas Random Forest yang dilatih dengan scikit-learn 1.4.2 terhadap runtime 1.6.1.

## Pembayaran dan refund POS

Rute staf memakai sesi dan CSRF. `POST /orders/{order}/pay` menerima `method=split`, `qris_amount` dan `cash_received` dalam rupiah bulat. Konfirmasi setelah kedua bagian diterima. Bagian QRIS harus positif dan kurang dari total. Kembalian dihitung dari uang tunai dikurangi sisa tagihan. Permintaan yang sama mengembalikan pembayaran semula. Rincian berbeda setelah pelunasan menghasilkan `409`.

Pada `POST /admin/orders/{order}/refunds`, owner mengisi `amount` total dan `qris_amount` khusus pembayaran gabungan, termasuk `0` bila seluruh refund tunai. Setiap bagian dibatasi oleh sisa dana metode tersebut. Refund dicatat di luar laci. Saat pemesanan kurir berlangsung, periksa hasil booking sebelum mencatat refund penuh. Refund penuh mencegah booking baru tanpa membatalkan booking yang sudah ada.

Untuk menyertakan foto, kirim `proof` sebagai multipart (JPEG, PNG atau WebP, maksimal 4 MB) bersama `amount`, `reference`, `reason`, dan bila perlu `qris_amount` serta `refunded_at` dalam WIB. Tanpa foto, JSON tetap berlaku. Percobaan ulang memakai referensi dan data yang sama. Foto berbeda untuk referensi yang sama menghasilkan `409`. Pencatatan tidak mengirim dana.

Daftar pesanan POS menyertakan `refund_proofs` berisi ID dan referensi bukti untuk owner. Hanya owner yang dapat membuka `GET /admin/orders/{order}/refunds/{refund}/proof` untuk pesanan yang sesuai. Cadangkan folder `refunds` pada disk privat bersama bukti keuangan.

Ringkasan owner di `GET /admin` menampilkan estimasi laba per cabang aktif hari ini, tagihan jatuh tempo, peringatan stok dan pengajuan. Filter cabang hanya berlaku untuk penjualan. Di dapur, pilih **Menu dapur** lalu **Uji suara pesanan**. Saat koneksi putus, periksa kembali tiket setelah layar tersambung.

### Batch, produksi dan keuangan (sesi web)

- Penerimaan langsung dan penerimaan PO menerima pasangan opsional `items.*.batch_code` (maksimal 80 karakter) dan `items.*.expires_on` (YYYY-MM-DD, paling awal tanggal penerimaan). `GET /kitchen/stock` menampilkan urutan batch bertanggal di cabang staf. Masa pakai mencakup tanggal yang tercantum, menurut WIB.
- Owner membuka `GET /admin/stock/production?branch={id}`. `POST /admin/stock/production` menerima `branch_id`, `ingredient_id` hasil, `batch_code`, `expires_on`, `output_quantity` bersih, `waste` hasil rusak, dan `inputs[]` berisi `ingredient_id` serta `quantity` satuan dasar. Kombinasi cabang, hasil dan batch mengidentifikasi satu produksi. Pengulangan dengan rincian berbeda ditolak.
- Owner membuka `GET /admin/finance` atau `GET /admin/finance.xlsx` dengan `branch`, `from`, `to` (maksimal 366 hari WIB, default awal bulan sampai hari ini). Perbandingan memakai periode sebelumnya dengan durasi sama. Daftar tagihan menunjukkan posisi terkini lintas periode. Margin menu lama tanpa snapshot resep dapat kosong.
- Di halaman Keuangan, pilih **Ubah cabang atau tanggal** lalu **Tampilkan laporan** untuk menerapkan filter. **Catat pengeluaran** memakai cabang yang tertera di judul. Buka **Tagihan pemasok** untuk mencatat cicilan. Setelah lunas, pilih **Lampirkan nota atau retur barang** jika diperlukan. Kontrak API tetap sama.
- `POST /admin/finance` menerima `branch_id`, `kind`, `reference` unik per cabang dan jenis, `posted_on` sampai hari ini, serta `note` dan `photo` opsional. Kirim ulang data identik untuk mencoba kembali. Semua jenis selain `expense` membutuhkan `purchase_id`. Nilai uang dalam rupiah bulat.
  - `invoice` memerlukan `due_on`. Server memakai total dan tanggal penerimaan. `payment` membayar utang dan `credit` mencatat pengembalian dana pemasok sesuai saldo. Keduanya memakai `amount`.
  - `return` memerlukan `purchase_item_id`, `quantity` dalam satuan pembelian dan `note`. Saldo batch asli harus cukup. Retur mengurangi utang. Dana kembali dicatat terpisah.
  - `expense` memerlukan `category` dan `amount`. Untuk pengeluaran atau pembayaran dari laci, sertakan `cash_movement_id` kas keluar dengan cabang, tanggal dan nominal sama. Satu mutasi hanya bisa dipakai sekali.
  - `photo` mewajibkan foto. Unggah JPEG, PNG atau WebP maksimal 4 MB lewat multipart. Hanya owner dapat mengunduh lewat `GET /admin/finance/{entry}/photo`.
