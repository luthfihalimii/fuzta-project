# Audit API Backend Pizza Fruzta — untuk Persiapan Integrasi Frontend

**Tahap: ANALISIS SAJA. Tidak ada kode frontend maupun backend yang diubah.**

| Item | Nilai |
|---|---|
| Repo backend | `https://github.com/luthfihalimii/fuzta-project` (public, baca-saja) |
| Branch default | **`main`** (dikonfirmasi via `git ls-remote --symref origin HEAD` → `ref: refs/heads/main HEAD`) |
| Commit yang dibaca | `0270830` — *"docs: kontrak akun customer"* |
| Frontend | repo ini (`pizzafuzta`), folder kerja `C:\Users\lenovo\Downloads\pizzafuzta` |
| `AGENTS.md` frontend | **TIDAK ADA** di repo ini (sudah dicari di seluruh proyek). Acuan pengganti: `README.md` frontend |
| `AGENTS.md` backend | Ada dan sudah dibaca (`AGENTS.md` di repo backend) |

> **Catatan aturan yang dipatuhi:** saya tidak membuka `.env`, tidak menyalin kredensial, dan tidak menjalankan perintah yang mengubah apa pun (tanpa `install`/`migrate`/`push`). Satu-satunya file yang ditulis: `docs/API_DOCUMENTATION.md` ini.

---

## A. Gambaran umum

| Aspek | Kenyataan | Sumber |
|---|---|---|
| Framework | **Laravel 13.17** | `composer.json` → `"laravel/framework": "^13.17"` |
| PHP | **^8.3** | `composer.json` → `"php": "^8.3"` |
| Paket autentikasi | **TIDAK ADA.** Bukan Sanctum, bukan Passport, bukan `tymon/jwt-auth` | `composer.json` tidak memuat ketiganya; `config/sanctum.php` **tidak ada** |
| Paket lain yang relevan | `inertiajs/inertia-laravel ^3.0` (UI staf), `laravel/reverb ^1.12` (WebSocket), `laravel/wayfinder`, `laravel/tinker`, `league/flysystem-aws-s3-v3 ^3.4` (S3/R2) | `composer.json` |
| Database | **PostgreSQL** (dev & produksi) | `.env.example` → `DB_CONNECTION=pgsql`, `DB_PORT=5432`, `DB_DATABASE=pizza_fruzta`; `README.md` → "PostgreSQL 16+" |
| Default config | `config/database.php` → `'default' => env('DB_CONNECTION', 'sqlite')` — fallback `sqlite` hanya bila env kosong | `config/database.php` baris 20 |
| Jumlah migrasi | 52 file | `database/migrations/` |
| Queue | `database` | `.env.example` → `QUEUE_CONNECTION=database` |
| Arsitektur | **Modular monolith** — controller API ada di `app/Modules/*/Http/Controllers/`, bukan di `app/Http/Controllers` | `routes/api.php` (import namespace `App\Modules\...`) |

**Tiga hal penting yang langsung memengaruhi integrasi:**

1. **Autentikasi customer bukan JWT.** Tidak ada guard `api` di `config/auth.php` (hanya guard `web` dengan driver `session`). API customer memakai **opaque bearer token** yang dicocokkan lewat hash. Detail di §F.
2. **Tidak ada `app/Http/Resources`.** Tidak ada kelas `JsonResource`. Bentuk respons dibangun manual oleh kelas `Support/*Payload.php` (mis. `CustomerOrderPayload`, `CatalogProductPayload`).
3. **Prefix API adalah `/api/v1`.** `bootstrap/app.php` mendaftarkan `api:` → Laravel menambahkan `/api`; `routes/api.php` menambahkan `Route::prefix('v1')`.

---

## B. Cara menjalankan lokal

Bersumber dari `README.md` bagian *Local setup* dan `composer.json` bagian `scripts.setup`.

### B.1 Prasyarat

| Komponen | Versi | Sumber |
|---|---|---|
| PHP | 8.3+ dengan `pdo_pgsql`, `mbstring`, `xml`, `curl`, `zip` | `README.md`, `composer.json` |
| Composer | 2 | `README.md` |
| PostgreSQL | 16+ | `README.md` |
| Bun | 1.4 | `README.md` (untuk UI staf Inertia) |

### B.2 Langkah

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Buat database (nama mengikuti `.env.example`):

```bash
createdb pizza_fruzta
```

Lalu:

```bash
bun install
php artisan migrate --seed
bun run build
php artisan serve
```

Buka `http://127.0.0.1:8000`.

> Ada juga shortcut `composer setup` yang menjalankan `composer install` → copy `.env` → `key:generate` → `migrate --force` → `bun install` → `bun run build` (`composer.json`, blok `scripts.setup`). Perhatikan: **tidak** memakai `--seed`, jadi seeder tidak ikut jalan.

### B.3 Port

| Layanan | Alamat | Sumber |
|---|---|---|
| HTTP API + UI staf | `http://127.0.0.1:8000` | `README.md` |
| Reverb (WebSocket) | `127.0.0.1:8080` | `README.md` bagian Realtime |
| PostgreSQL | `5432` | `.env.example` (`DB_PORT=5432`) |

> **Jangan tertukar:** `8080` adalah WebSocket Reverb, **bukan** API HTTP. Semua panggilan REST ke `http://localhost:8080/api` akan gagal.

### B.4 Migrasi & seeder

`php artisan migrate --seed` menjalankan `database/seeders/DatabaseSeeder.php`, yang memanggil:

| Seeder | Isi |
|---|---|
| `UnitSeeder` | satuan (`database/seeders/UnitSeeder.php`) |
| *(inline di DatabaseSeeder)* | 2 cabang: `PF-01` "Pizza Fruzta Pusat", `PF-02` "Pizza Fruzta Cabang 2" |
| *(inline di DatabaseSeeder)* | User staf: owner + kasir & dapur per cabang (semua password `password`) |
| `SupplierSeeder` | supplier (`database/seeders/SupplierSeeder.php`) |
| `PilotDemoSeeder` | katalog contoh: kategori, produk, varian, modifier group, bahan — **hanya bila bukan production** (`app()->isProduction()` guard) |

**Akun staf hasil seed** (dari `README.md`): `owner@pizzafruzta.test`, `kasir.pf-01@pizzafruzta.test`, `dapur.pf-01@pizzafruzta.test`, `kasir.pf-02@pizzafruzta.test`, `dapur.pf-02@pizzafruzta.test`.

> **Penting untuk frontend:** semua akun di atas adalah **user staf** (login UI Inertia, berbasis email + session). **Tidak ada akun customer yang di-seed.** Untuk menguji `/api/v1/auth/login`, daftar dulu lewat `POST /api/v1/auth/register`.

**Dua konsekuensi data seed yang memengaruhi pengujian** (dari migrasi, bukan asumsi):

1. `opens_at`/`closes_at` punya default DB `09:00`/`21:00` — `database/migrations/2026_10_31_000002_add_opening_hours_to_branches_table.php`. Seeder tidak mengisinya, jadi cabang hasil seed mengikuti default itu.
2. `delivery_area_id` **nullable tanpa default** — `database/migrations/2026_11_01_000004_add_delivery_area_to_branches.php`. Seeder tidak mengisinya → `supports_delivery` bernilai `false` (lihat `app/Modules/Branches/Http/Controllers/Api/BranchApiController.php`), dan quote `delivery` akan gagal `422` "Cabang ini tidak melayani pengiriman." (`app/Modules/Delivery/Actions/QuoteDelivery.php`).

### B.5 Proses tambahan (opsional untuk kerja API)

```bash
php artisan queue:work          # job shipment + broadcast realtime
php artisan reverb:start        # WebSocket
php artisan schedule:work       # orkestrasi order kedaluwarsa & prune token
```

Sumber: `README.md` bagian Realtime dan "Tiga proses yang harus jalan di produksi".

---

## C. Daftar endpoint

**Prefix lengkap: `/api/v1`.** Sumber: `routes/api.php`, dengan `bootstrap/app.php` mendaftarkan `api: __DIR__.'/../routes/api.php'`.

Legenda **Login**: `—` publik · `Wajib` bearer token · `Opsional` guest boleh, tapi bila header dikirim harus valid.

| # | Method | Path lengkap | Login | Middleware | Controller |
|---|---|---|---|---|---|
| 1 | GET | `/api/v1/branches` | — | `throttle:customer-public` | `App\Modules\Branches\Http\Controllers\Api\BranchApiController@index` |
| 2 | GET | `/api/v1/products` | — | `throttle:customer-public` | `App\Modules\Catalog\Http\Controllers\Api\CatalogProductController@index` |
| 3 | GET | `/api/v1/delivery/areas` | — | `throttle:customer-public` | `App\Modules\Delivery\Http\Controllers\DeliveryAreaController@index` |
| 4 | GET | `/api/v1/orders/{token}` | — | `throttle:customer-public` | `App\Modules\Ordering\Http\Controllers\Api\CustomerOrderController@show` |
| 5 | POST | `/api/v1/checkout/quote` | Opsional | `throttle:customer-checkout`, `customer.auth:optional` | `App\Modules\Ordering\Http\Controllers\Api\CheckoutController@quote` |
| 6 | POST | `/api/v1/orders` | Opsional | `throttle:customer-checkout`, `customer.auth:optional` | `App\Modules\Ordering\Http\Controllers\Api\CheckoutController@store` |
| 7 | POST | `/api/v1/auth/register` | — | `throttle:customer-auth` | `App\Modules\Customers\Http\Controllers\Api\AuthController@register` |
| 8 | POST | `/api/v1/auth/login` | — | `throttle:customer-auth` | `App\Modules\Customers\Http\Controllers\Api\AuthController@login` |
| 9 | POST | `/api/v1/auth/logout` | Wajib | `customer.auth`, `throttle:customer-me` | `App\Modules\Customers\Http\Controllers\Api\AuthController@logout` |
| 10 | GET | `/api/v1/me` | Wajib | `customer.auth`, `throttle:customer-me` | `App\Modules\Customers\Http\Controllers\Api\MeController@show` |
| 11 | PATCH | `/api/v1/me` | Wajib | `customer.auth`, `throttle:customer-me` | `App\Modules\Customers\Http\Controllers\Api\MeController@update` |
| 12 | GET | `/api/v1/me/orders` | Wajib | `customer.auth`, `throttle:customer-me` | `App\Modules\Customers\Http\Controllers\Api\OrderHistoryController` (invokable) |
| 13 | GET | `/api/v1/me/addresses` | Wajib | `customer.auth`, `throttle:customer-me` | `App\Modules\Customers\Http\Controllers\Api\AddressController@index` |
| 14 | POST | `/api/v1/me/addresses` | Wajib | `customer.auth`, `throttle:customer-me` | `...AddressController@store` |
| 15 | PATCH | `/api/v1/me/addresses/{id}` | Wajib | `customer.auth`, `throttle:customer-me` | `...AddressController@update` (route `whereNumber`) |
| 16 | DELETE | `/api/v1/me/addresses/{id}` | Wajib | `customer.auth`, `throttle:customer-me` | `...AddressController@destroy` (route `whereNumber`) |
| 17 | POST | `/api/v1/webhooks/doku` | — (signature) | *tanpa middleware* | `App\Modules\Payments\Http\Controllers\Api\DokuWebhookController` |
| 18 | POST | `/api/v1/webhooks/biteship` | — (signature) | *tanpa middleware* | `App\Modules\Delivery\Http\Controllers\BiteshipWebhookController` |

**Catatan penting:**

- **Tidak ada endpoint detail produk** (`GET /products/{id}`). Di `routes/api.php` hanya ada `Route::get('/products', ...)` untuk daftar. Route `/products/...` yang lain berada di `routes/web.php` di bawah grup admin staf (Inertia + session), bukan API customer.
- **Tidak ada endpoint pesanan yang bisa dibatalkan customer.** Pembatalan dilakukan staf (`README.md` bagian batasan).
- Endpoint **17 & 18 internal** — dipanggil DOKU/Biteship, jangan dipakai frontend.
- Rate limit (dari `app/Providers/AppServiceProvider.php` → `configureRateLimiting()`): `customer-public` 60/menit per IP, `customer-auth` 5/menit per IP, `customer-me` 60/menit per customer, `customer-checkout` 10/menit per IP.
- `bootstrap/app.php` menambahkan middleware global `SecurityHeaders` (`X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin`) — lihat `app/Http/Middleware/SecurityHeaders.php`.

---

## D. Detail endpoint yang relevan untuk frontend

### D.1 Daftar produk — `GET /api/v1/products`

**Query (bukan body):**

| Field | Tipe | Aturan | Sumber |
|---|---|---|---|
| `branch_id` | integer | **wajib**, harus `exists:branches,id,is_active,true` | `CatalogProductController@index` |

Bila `branch_id` tidak ada/tidak valid → `422`.

**Respons sukses `200`** — dibungkus key `products`:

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
      "image_url": "http://127.0.0.1:8000/storage/products/abc.jpg",
      "variants": [ { "id": 1, "name": "S", "price": 90000 } ],
      "modifier_groups": [
        {
          "id": 3,
          "name": "Topping tambahan",
          "modifiers": [ { "id": 7, "name": "Nugget", "price_delta": 15000 } ]
        }
      ]
    }
  ]
}
```

Sumber bentuk: `app/Modules/Catalog/Support/CatalogProductPayload.php`.

- `category` bisa `null`.
- `weight_grams` bisa `null` (kolom nullable — `database/migrations/2026_11_01_000003_add_weight_to_products.php`).
- Hanya produk `is_active` **dan** tersedia di cabang (`product_branch_availability.is_available = true`) yang muncul (`CatalogProductController`).
- Varian hanya yang `is_active`, diurut `sort_order` lalu `id`. Modifier juga hanya yang aktif.

**Detail produk:** **tidak tersedia sebagai endpoint.** Bila frontend butuh halaman detail, harus memakai data dari daftar ini.

### D.2 Login — `POST /api/v1/auth/login`

**Body:**

| Field | Tipe | Aturan | Sumber |
|---|---|---|---|
| `phone` | string | wajib, string | `app/Http/Requests/LoginCustomerRequest.php` |
| `password` | string | wajib, string (tanpa aturan panjang di login) | idem |

Normalisasi `phone` sebelum validasi: buang spasi, `-`, `(`, `)`, `.`; `+62…` → `0…`; `62…` → `0…` (`app/Modules/Customers/Support/PhoneNumber.php`).

> **Tidak ada field `email`.** Login customer memakai nomor HP.

**Respons sukses `200`** (bentuk sama dengan register — `AuthController::authResponse`):

```json
{
  "customer": { "id": 7, "name": "Budi Santoso", "phone": "081234567890", "created_at": "..." },
  "token": "40 karakter acak",
  "expires_at": "..."
}
```

**Respons error:**

| Kasus | Status | Body | Sumber |
|---|---|---|---|
| Password salah / nomor tak dikenal | **`422`** | `{"message":..., "errors":{"phone":["Nomor HP atau password salah."]}}` | `app/Modules/Customers/Actions/LoginCustomer.php` |
| Akun nonaktif | **`422`** | `errors.phone: ["Akun tidak aktif."]` | idem |
| Field kosong | `422` | `errors.phone` / `errors.password` ("Nomor HP wajib diisi." / "Password wajib diisi.") | `LoginCustomerRequest::messages()` |
| Rate limit | `429` | format Laravel | `AppServiceProvider` (5/menit) |

> Login **tidak** memakai `401`. `401` hanya untuk bearer token yang bermasalah.

### D.3 Register — `POST /api/v1/auth/register`

| Field | Tipe | Aturan | Sumber |
|---|---|---|---|
| `name` | string | wajib, max 255 | `app/Http/Requests/RegisterCustomerRequest.php` |
| `phone` | string | wajib, regex **`/^08\d{8,12}$/`** (setelah normalisasi) | idem |
| `password` | string | wajib, **min 8** | idem (`Password::min(8)`) |

**Respons `201`:** bentuk sama seperti login (`customer`, `token`, `expires_at`).

**Error:** `422` pada `phone` → "Nomor HP sudah terdaftar." (juga ditangani untuk race condition via unique constraint — `app/Modules/Customers/Actions/RegisterCustomer.php`).

### D.4 Profil — `GET /api/v1/me` & `PATCH /api/v1/me`

`GET` → `200`:

```json
{ "customer": { "id": 7, "name": "...", "phone": "...", "created_at": "...", "addresses_count": 2 } }
```

`PATCH` body: **hanya `name`** (wajib, max 255). Field lain diabaikan; nomor HP tidak bisa diubah (`app/Modules/Customers/Http/Controllers/Api/MeController.php`, `UpdateCustomerProfileRequest.php`).

### D.5 Buat pesanan — `POST /api/v1/orders`

Lihat §H (bagian khusus).

### D.6 Riwayat pesanan — `GET /api/v1/me/orders`

Query: `page` (opsional).

```json
{
  "orders": [
    {
      "order_number": "PF-PF-01-20261101-0001",
      "token": "uuid",
      "created_at": "...",
      "channel": "delivery",
      "status": "queued",
      "payment_status": "unpaid",
      "delivery_status": null,
      "total": 155000
    }
  ],
  "meta": { "current_page": 1, "last_page": 4, "per_page": 10, "total": 33 }
}
```

Sumber: `app/Modules/Customers/Http/Controllers/Api/OrderHistoryController.php` + `app/Modules/Ordering/Support/CustomerOrderSummaryPayload.php`. Pagination 10/halaman, terbaru dulu. **Tidak ada `links`.**
Hanya order yang dibuat **sambil login**; order tamu tidak pernah muncul walau nomor HP sama.

### D.7 Cek status pesanan — `GET /api/v1/orders/{token}`

Tanpa login. `{token}` harus UUID, kalau tidak → `404`. Respons `{ "order": { ... } }` bentuk sama dengan §H.

---

## E. Format respons

| Pertanyaan | Jawaban | Sumber |
|---|---|---|
| Dibungkus `data`? | **Tidak.** Setiap endpoint memakai key bernama sendiri: `products`, `branches`, `areas`, `options`, `order`, `orders`, `customer`, `addresses`, `address` | seluruh controller API |
| Daftar berhalaman? | Hanya `/me/orders`, dan hanya `meta` (`current_page`, `last_page`, `per_page`, `total`) — **tanpa `links`** | `OrderHistoryController` |
| Konvensi key | **snake_case** di semua payload (`base_price`, `image_url`, `modifier_groups`, `customer_phone`, `order_number`, `payment_status`) | `CatalogProductPayload`, `CustomerOrderPayload`, dll. |
| Tipe harga | **number (integer)**. Kolom `integer`/`bigInteger` → PHP int → JSON number. Tidak ada string, tidak ada desimal | `database/migrations/2026_10_26_000005_create_products_table.php` (`base_price` integer), `..._create_orders_table.php` (`subtotal`, `total` bigInteger), `..._create_order_items_table.php` (`unit_price`, `line_total` bigInteger) |
| Gambar produk | Field `image_url` berisi **URL absolut**, dibentuk `Storage::disk(config('images.disk'))->url($product->image)`. Untuk disk `public`: `APP_URL + '/storage'`. Untuk `r2`: `R2_PUBLIC_BASE_URL` | `app/Modules/Catalog/Models/Product.php` (`imageUrl()`), `config/filesystems.php`, `config/images.php` |
| Nilai `null` | Banyak field boleh `null`: `description`, `category`, `weight_grams`, `image_url`, `delivery_status`, `tracking_url`, `note` | payload terkait |
| Tanggal | `toIso8601String()` | `CustomerPayload`, `CustomerOrderPayload` |

> **Catatan `image_url`:** bentuknya URL absolut, **tetapi host-nya bergantung `APP_URL`**. Bila `APP_URL` di `.env` tidak cocok dengan alamat yang diakses browser, URL gambar akan menunjuk host yang salah. Ini bukan bug kode, tapi konfigurasi yang wajib dicek saat uji.

---

## F. Autentikasi

### F.1 Ringkasan

| Aspek | Nilai | Sumber |
|---|---|---|
| Jenis token | **Opaque bearer token**, **bukan JWT** (tidak ada segmen `header.payload.signature`) | `app/Modules/Customers/Actions/IssueCustomerToken.php` |
| Pembuatan token | `Str::random(40)` → 40 karakter alfanumerik | idem |
| Penyimpanan server | Hanya `hash('sha256', $raw)` di kolom `customer_tokens.token_hash` | idem + `app/Modules/Customers/Models/CustomerToken.php` |
| Masa berlaku | **30 hari** (`now()->addDays(30)`) | idem |
| Dikembalikan | Hanya sekali, di respons register/login | `AuthController` |
| Multi-login | Setiap login/register menerbitkan token baru; token lama tetap valid sampai kedaluwarsa | `README.md`, `IssueCustomerToken` |
| Logout | Mencabut **hanya token yang dipakai** → `204` | `AuthController::logout` |
| Update `last_used_at` | Maksimal 1×/jam | `app/Http/Middleware/AuthenticateCustomer.php` |

### F.2 Header

```
Authorization: Bearer <token>
```

Regex middleware: `/^Bearer\s+(\S+)$/i` (`AuthenticateCustomer.php`).

### F.3 Perilaku saat token tidak valid

Dari `app/Http/Middleware/AuthenticateCustomer.php`:

| Kondisi | Status | Body |
|---|---|---|
| Mode `required`, header tidak ada | `401` | `{"message":"Silakan masuk terlebih dahulu."}` |
| Header ada tapi format bukan `Bearer <token>` | `401` | idem (tidak jatuh ke jalur guest) |
| Token tidak dikenal | `401` | idem |
| Token kedaluwarsa | `401` | idem |
| Customer pemilik token `is_active = false` | `401` | idem |
| Mode `optional`, header tidak ada | lanjut sebagai guest | — |
| Mode `optional`, header ada tapi tidak valid | `401` | idem |

Bentuk `401` hanya `message` (tanpa `errors`), karena berasal dari `abort()`.

### F.4 Pengaruh bearer pada checkout

Bila `POST /checkout/quote` atau `POST /orders` dikirim dengan bearer valid:

- `customer_name` & `customer_phone` **ditimpa dari profil** — `StoreCustomerOrderRequest::prepareForValidation()`.
- `customer_id` **tidak pernah** dipercaya dari body; ditetapkan dari token (`CheckoutController@store`).
- Order tercatat milik akun → muncul di `GET /me/orders`.

---

## G. CORS

Isi `config/cors.php`:

| Opsi | Nilai |
|---|---|
| `paths` | `['api/*']` |
| `allowed_methods` | `GET`, `POST`, `PATCH`, `DELETE`, `OPTIONS` |
| `allowed_origins` | dari `env('CORS_ALLOWED_ORIGINS', '*')`, dipisah koma, di-`trim`, entri kosong dibuang |
| `allowed_origins_patterns` | `[]` |
| `allowed_headers` | `['*']` |
| `exposed_headers` | `[]` |
| `max_age` | `0` |
| `supports_credentials` | `false` |

**Apakah `http://localhost:5173` diizinkan?**

- Jika `CORS_ALLOWED_ORIGINS` **tidak diset** → default `*` → **ya, diizinkan** (semua origin).
- Jika diset ke daftar domain produksi → **hanya** origin yang ada di daftar itu.
- **TIDAK PASTI** untuk instance yang kamu jalankan: nilai `CORS_ALLOWED_ORIGINS` ada di `.env` yang tidak saya baca. Verifikasi sendiri (§1).

**Apakah header `Authorization` diizinkan?** **Ya.** `allowed_headers = ['*']`, jadi `Authorization`, `Idempotency-Key`, dan `Content-Type` semuanya lolos preflight.

**Catatan:** `supports_credentials = false` → jangan mengirim cookie lintas origin. Autentikasi hanya lewat header `Authorization`. Ini sesuai dengan desain token bearer.

---

## H. Pembuatan pesanan

Sumber: `app/Modules/Ordering/Http/Controllers/Api/CheckoutController.php`, `app/Http/Requests/StoreCustomerOrderRequest.php`, `app/Modules/Ordering/Actions/CreateCustomerOrder.php`, `app/Modules/Catalog/Actions/PriceOrderItems.php`.

### H.1 Header wajib

`Idempotency-Key`: string non-kosong, **maks 100 karakter**. Kosong/terlalu panjang → `422` (`CheckoutController@store`).

Aturan (dari `CreateCustomerOrder::findExistingByKey`):

- Kunci unik per **`(branch_id, idempotency_key)`**, bukan global.
- Replay key sama + cabang sama + **pemilik sama** → `200` + order yang sama.
- Replay key sama tapi **pemilik berbeda** (customer lain, atau guest vs customer) → `409` "Kunci idempotensi sudah dipakai."

### H.2 Field body

| Field | Tipe | Aturan | Sumber |
|---|---|---|---|
| `branch_id` | integer | wajib, `exists:branches,id` | `StoreCustomerOrderRequest` |
| `fulfillment` | string | wajib, `pickup` \| `delivery` | idem |
| `customer_name` | string | wajib, max 255 (ditimpa profil bila bearer valid) | idem |
| `customer_phone` | string | wajib, regex **`/^08[0-9]{8,13}$/`** (ditimpa profil bila bearer valid) | idem |
| `note` | string | nullable, max 500 | idem |
| `delivery_address` | string | wajib bila `delivery`, max 500 | idem |
| `delivery_area_id` | string | nullable + wajib bila `delivery`, max 64 | idem |
| `courier_name` | string | nullable + wajib bila `delivery`, max 100 | idem |
| `courier_service` | string | nullable + wajib bila `delivery`, max 100 | idem |
| `items` | array | wajib, 1–100 item | idem |
| `items.*.product_id` | integer | wajib, `exists:products,id` | idem |
| `items.*.variant_id` | integer | nullable, `exists:product_variants,id` | idem |
| `items.*.modifier_ids` | array<int> | opsional, tiap id `distinct` + `exists:modifiers,id` | idem |
| `items.*.quantity` | integer | wajib, 1–99 | idem |
| `items.*.note` | string | nullable, max 255 | idem |

### H.3 Apakah backend menghitung ulang harga dari ID produk?

**Ya, sepenuhnya.** `PriceOrderItems` mengambil `Product` dari DB dan menghitung:

- `unit_price` = harga varian bila `variant_id` dikirim, jika tidak `base_price`. Bila produk punya varian aktif tapi `variant_id` kosong → `422` "Pilih varian produk ini."
- `price_delta` modifier ditambahkan ke `unit_price`.
- `line_total` = `unit_price × quantity`.
- `subtotal` = jumlah `line_total`; `total` = `subtotal + delivery_fee` (`CreateCustomerOrder`).

Harga/ongkir/total yang dikirim klien **diabaikan**. Terdokumentasi juga di `README.md` dan komentar `routes/api.php`.

Ongkir dihitung ulang saat create: `CheckoutController@store` memanggil `QuoteDelivery` lagi, lalu mencocokkan `courier_name` + `courier_service` persis dengan opsi hasil quote. Tidak cocok → `422` "Kurir atau layanan tidak tersedia untuk alamat ini."

### H.4 Respons setelah berhasil

- `201` bila order baru; `200` bila replay key.
- `order` selalu `status = queued`, `payment_status = unpaid`.
- `channel` = `takeaway` (pickup) atau `delivery`.
- Respons memuat `payment_url` (DOKU) dan `payment_expires_at`.

```json
{
  "order": {
    "order_number": "PF-PF-01-20261101-0001",
    "branch_id": 1,
    "token": "uuid",
    "channel": "delivery",
    "status": "queued",
    "payment_status": "unpaid",
    "subtotal": 140000,
    "delivery_fee": 15000,
    "total": 155000,
    "customer_name": "Budi Santoso",
    "customer_phone": "081234567890",
    "note": null,
    "delivery_address": "...",
    "courier_name": "Gojek",
    "courier_service": "Instant",
    "delivery_status": null,
    "tracking_url": null,
    "created_at": "...",
    "items": [
      {
        "product_name": "Pizza Margherita",
        "variant_name": "S",
        "quantity": 1,
        "unit_price": 110000,
        "line_total": 110000,
        "note": null,
        "modifiers": [ { "modifier_name": "Keju ekstra", "price_delta": 20000 } ]
      }
    ]
  },
  "token": "uuid",
  "payment_url": "https://checkout.doku.com/...",
  "payment_expires_at": "..."
}
```

Bila DOKU gagal → `502`, tapi **order sudah tersimpan** (`unpaid`):

```json
{ "message": "Pembayaran online sedang tidak tersedia. Coba lagi dengan Idempotency-Key yang sama.", "token": "uuid" }
```

**Validasi tambahan di action** (`CreateCustomerOrder`): `422` "Cabang tidak aktif." / "Cabang sedang tutup." / "Pesanan harus memiliki minimal satu item."

---

## I. File yang dibaca & yang tidak bisa diakses

### I.1 Dibaca penuh

| File | Dipakai untuk |
|---|---|
| `README.md` | setup, port, seeder, proses produksi |
| `AGENTS.md` (backend) | aturan arsitektur & bisnis |
| `composer.json` | versi Laravel/PHP, paket autentikasi |
| `routes/api.php`, `routes/web.php` (sebagian) | daftar endpoint & middleware |
| `bootstrap/app.php` | alias middleware, prefix api, exception JSON |
| `config/auth.php`, `config/cors.php`, `config/database.php`, `config/services.php`, `config/images.php`, `config/filesystems.php` | autentikasi, CORS, DB, storage gambar |
| `app/Http/Middleware/AuthenticateCustomer.php` | format & validasi token |
| `app/Http/Middleware/SecurityHeaders.php` | header keamanan |
| `app/Providers/AppServiceProvider.php` (bagian rate limiter) | batas request |
| `app/Http/Requests/*` (Login/Register/StoreCustomerOrder/QuoteCustomerOrder/StoreCustomerAddress/Customer) | aturan validasi |
| `app/Modules/Branches/.../BranchApiController.php`, `Support/OpeningHours.php` | cabang & jam buka |
| `app/Modules/Catalog/.../CatalogProductController.php`, `Support/CatalogProductPayload.php`, `Actions/PriceOrderItems.php`, `Models/Product.php` | produk & perhitungan harga |
| `app/Modules/Customers/...` (AuthController, MeController, OrderHistoryController, AddressController, Actions Issue/Login/Register, Support PhoneNumber/CustomerPayload/CustomerAddressPayload, Models CustomerToken) | akun & profil |
| `app/Modules/Delivery/.../DeliveryAreaController.php`, `Actions/QuoteDelivery.php`, `Clients/BiteshipClient.php` (bagian `areas()`) | area & ongkir |
| `app/Modules/Ordering/.../CheckoutController.php`, `Api/CustomerOrderController.php`, `Actions/CreateCustomerOrder.php`, `Support/CustomerOrderPayload.php`, `Support/CustomerOrderSummaryPayload.php`, `Enums/*` | checkout & status |
| `database/seeders/DatabaseSeeder.php`, `PilotDemoSeeder.php` (sebagian) | isi seed |
| migrasi `create_products`, `add_image_to_products`, `add_weight_to_products`, `create_orders`, `create_order_items`, `add_opening_hours_to_branches`, `add_delivery_area_to_branches`, `create_product_branch_availability` | tipe kolom & default |
| `docs/api.md` (backend) | pembanding terhadap kode |

### I.2 Tidak ada / tidak bisa diakses

| Item | Status |
|---|---|
| `app/Http/Resources/` | **tidak ada** di repo (bukan error baca) |
| `config/sanctum.php` | **tidak ada** → mengonfirmasi Sanctum tidak dipakai |
| `AGENTS.md` di repo frontend | **tidak ada** |
| `vendor/` | tidak ada → `php artisan route:list`, `composer`, `migrate` tidak bisa dijalankan |
| `.env` | **sengaja tidak dibuka** (aturan keras) |
| `config/auth.php` bagian provider | dibaca sebagian (baris relevan saja), bukan seluruh file |
| `database/migrations/*` | hanya yang relevan; 52 file tidak dibaca satu per satu |
| `PilotDemoSeeder.php` | dibaca sebagian (pola `firstOrCreate`/`updateOrCreate`) — isi produk persisnya tidak dirinci |

### I.3 Hasil pemindaian rahasia ter-commit

- `git ls-files` → hanya **`.env.example`** yang ter-commit (`.env` masuk `.gitignore`). **Tidak ada `.env` asli** di repo.
- Pemindaian pola kunci (`client_secret`, `api_key`, `AKIA...`, private key) menemukan beberapa file, **tetapi semuanya false positive**: isinya pemanggilan `env()`/`config()` (`config/services.php`, `app/Modules/Payments/Clients/DokuClient.php`, `app/Modules/Delivery/Clients/BiteshipClient.php`) serta daftar redaksi di `app/Modules/Identity/Actions/WriteAuditLog.php`. **Tidak ada nilai rahasia literal yang ter-commit** pada file-file tersebut.
- **Catatan jenis (tanpa nilai):** `.env.example` memuat **kunci Reverb dev** (`REVERB_KEY`, `REVERB_SECRET`, `VITE_REVERB_APP_KEY`) yang oleh README disebut "dev-stable". Ini bukan rahasia produksi, tetapi **jangan** dipakai ulang di produksi.

---

## Perbandingan dengan frontend

Sumber frontend yang dibaca: `src/types/product.ts`, `src/types/order.ts`, `src/types/auth.ts`, `src/services/productService.ts`, `src/services/authService.ts`, `src/services/orderService.ts`, `src/services/mockUtils.ts`, `src/api/client.ts`, `src/config/env.ts`, serta (untuk konteks pemakaian) `src/stores/auth.ts`, `src/stores/cart.ts`, `src/views/CheckoutView.vue`, `src/views/MenuView.vue`, `src/views/LoginView.vue`, `src/components/product/ProductCard.vue`.

### T1. Path & base URL

| Asumsi frontend | Kenyataan backend | Sumber |
|---|---|---|
| `VITE_API_URL = http://localhost:8080/api` | `http://127.0.0.1:8000/api/v1` | `README.md`, `bootstrap/app.php`, `routes/api.php` |
| `GET /products` | `GET /products?branch_id=` (wajib) | `CatalogProductController` |
| `POST /auth/login` | sama path, body `{phone, password}` | `routes/api.php`, `LoginCustomerRequest` |
| `POST /orders` | sama path, body + header berbeda | `StoreCustomerOrderRequest` |
| *(tidak ada)* | `GET /branches`, `GET /delivery/areas`, `POST /checkout/quote`, `GET /orders/{token}`, `POST /auth/register`, `GET /me/orders`, `/me/addresses` | `routes/api.php` |
| `vite.config.ts` proxy `/api` → `localhost:8080` | bertabrakan dengan port Reverb | `README.md`, `config/reverb` (via `.env.example` `REVERB_PORT=8080`) |

### T2. Produk — `src/types/product.ts`

| Frontend | Backend | Jenis selisih |
|---|---|---|
| `id: string` | `id: number` | tipe |
| `name` | `name` | cocok |
| `description` | `description` | cocok (backend bisa `null`) |
| `price: number` | **`base_price`** | **nama key** |
| `imageUrl: string \| null` | **`image_url`** | **nama key** |
| — | `category`, `weight_grams`, `variants[]`, `modifier_groups[]` | field baru |
| respons = array | respons = `{ products: [...] }` | **pembungkus** |

### T3. Auth — `src/types/auth.ts`

| Frontend | Backend | Jenis selisih |
|---|---|---|
| `LoginResponse.user` | **`customer`** | nama key |
| `AuthUser.email` | **`phone`** | field berbeda (backend tidak punya email) |
| `AuthUser.id: string` | `id: number` | tipe |
| `token` | `token` | cocok |
| — | `expires_at` | field baru |
| request `{email, password}` | `{phone, password}` | **body** |
| *(tidak ada)* | `POST /auth/register` | endpoint baru |
| storage `{token, user}` | `{token, customer, expires_at}` | bentuk |

### T4. Pesanan — `src/types/order.ts`

| Frontend | Backend | Jenis selisih |
|---|---|---|
| `items[].productId` | **`items[].product_id`** (+ number) | nama key + tipe |
| `recipientName` | **`customer_name`** | nama key |
| `phone` | **`customer_phone`** | nama key |
| `address` | **`delivery_address`** | nama key |
| — | `branch_id`, `fulfillment` (**wajib**) | field baru |
| — | `delivery_area_id`, `courier_name`, `courier_service` | field baru (wajib utk delivery) |
| — | header `Idempotency-Key` | header baru |
| `CreateOrderResponse.orderId` | **`order.order_number`** + `token` | nama key |
| — | `payment_url`, `payment_expires_at` | field baru (wajib utk alur bayar) |

### T5. Validasi

| Aturan | Frontend | Backend | Dampak |
|---|---|---|---|
| Regex HP | `/^(\+62\|62\|0)8[1-9][0-9]{6,10}$/` | order: `/^08[0-9]{8,13}$/` | **`+62…` lolos di frontend, ditolak backend** |
| Normalisasi HP | buang spasi & `-` | order **tidak** menormalkan; register/login/alamat **menormalkan** | perlu normalisasi sendiri sebelum order |
| Nama | min 3 | max 255, tanpa min | longgar |
| Alamat | min 10 | max 500, tanpa min | longgar |
| Catatan | max 200 | max 500 | longgar |

### T6. Error

| Asumsi frontend | Kenyataan backend | Sumber |
|---|---|---|
| `messageFrom()` hanya baca `data.message` | error validasi menyimpan detail di `data.errors[field][0]` | `src/api/client.ts` vs format Laravel |
| login gagal = `401` | login gagal = **`422`** | `LoginCustomer` |
| `401` = sesi berakhir | benar (hanya untuk bearer invalid) | `AuthenticateCustomer` |

`client.ts` sudah menangani `401` dengan logout + redirect — **konsisten** dengan backend.

---

## Usulan perubahan (BELUM dilaksanakan)

> Semua usulan di bawah hanya menyentuh `src/types/*` dan `src/services/*`, dengan **satu pengecualian** yang saya beri alasan kuat. Tidak ada yang saya kerjakan.

### U1. `src/types/product.ts`

- **Pemetaan:** `id: number`; `price` → `base_price`; `imageUrl` → `image_url`; tambah `category: {id:number;name:string} | null`, `weight_grams: number | null`, `variants: {id:number;name:string;price:number}[]`, `modifier_groups: {id:number;name:string;modifiers:{id:number;name:string;price_delta:number}[]}[]`. `description: string | null`.
- **Risiko:** sedang. `ProductCard.vue` dan `CartItem` memakai `product.price`/`product.imageUrl`; bila tipe diubah tanpa mapper, TypeScript akan menandai error di komponen. Mitigasi: **jangan** ubah tipe mentah; tambahkan tipe `ApiProduct` (bentuk backend) **plus** fungsi mapper ke `Product` yang sudah ada, sehingga komponen tidak perlu disentuh.

### U2. `src/services/productService.ts`

- **Pemetaan:** tambah parameter `branchId: number`; baca `res.products` (buang pembungkus); map `base_price`→`price`, `image_url`→`imageUrl`.
- **Risiko:** **tinggi bila tanpa cabang.** Tidak ada nilai default `branch_id`; tanpa itu semua request `422`. Perlu keputusan produk: cabang dipilih user, atau di-hardcode sementara dari `GET /branches`.

### U3. `src/types/auth.ts`

- **Pemetaan:** `LoginResponse.user` → `customer`; `AuthUser.email` → `phone: string`; `id: number`; tambah `expires_at: string`; ubah request login menjadi `{ phone, password }`; tambah tipe `RegisterPayload`.
- **Risiko:** tinggi permukaan. `Header.vue` menampilkan `auth.user.email`, `stores/auth.ts` menyimpan `pf_session` berisi `{token,user}`, dan `CheckoutView.vue` memakai `auth.user?.name`. Perlu migrasi storage (sesi lama akan gagal parse bentuk baru → tangani dengan fallback `null`).
- **Rekomendasi:** pertahankan **satu** bentuk domain (`AuthUser` dengan `phone`) dan map di `authService`, sehingga `Header.vue`/store cukup berubah minimal.

### U4. `src/services/authService.ts`

- **Pemetaan:** kirim `{phone, password}`; map `customer`→`user`; tambah `register()`.
- **Risiko:** rendah–sedang. Mock login saat ini memvalidasi `password.length >= 6`; backend menuntut **min 8** untuk register dan tanpa aturan panjang di login. Samakan agar perilaku mock tidak menyesatkan.

### U5. `src/types/order.ts`

- **Pemetaan:** `CreateOrderPayload` → `{branch_id, fulfillment, customer_name, customer_phone, delivery_address?, delivery_area_id?, courier_name?, courier_service?, note?, items:[{product_id, variant_id?, modifier_ids?, quantity, note?}]}`. Respons → `{order: {...}, token, payment_url, payment_expires_at}`.
- **Risiko:** tinggi. `CheckoutView.vue` saat ini mengirim bentuk lama dan menampilkan `orderId`; tanpa penyesuaian view, checkout tidak akan pernah berhasil. Karena aturan membatasi perubahan pada `types`+`services`, ini perlu persetujuan khusus untuk menyentuh view.

### U6. `src/services/orderService.ts`

- **Pemetaan:** tambah header `Idempotency-Key` (UUID per checkout), endpoint tetap `/orders`; tambah `quoteDelivery()` dan `getOrderByToken()`.
- **Risiko:** sedang. `client.ts` **belum mendukung** header kustom per-request? — sebenarnya **mendukung** (`RequestOptions.headers` ada di `src/api/client.ts`), jadi tidak perlu mengubah client untuk idempotency. Namun `post()` tidak punya parameter header terpisah; header bisa dikirim via `options.headers`. Aman.

### U7. *(alasan kuat)* `src/api/client.ts`

Dua hal yang **tidak bisa** diselesaikan dari `types`/`services` saja:

1. **Pesan error per-field.** `messageFrom()` mengabaikan `data.errors`. Tanpa perubahan di sini, pesan seperti "Nomor HP sudah terdaftar." dan "Cabang sedang tutup." tidak akan pernah tampil.
2. **`Idempotency-Key`** — sebenarnya bisa lewat `options.headers`, **tidak wajib** ubah client.

- **Usulan minimal:** di `ApiError`, simpan `errors?: Record<string, string[]>`; di `messageFrom()`, bila `errors` ada, ambil pesan pertama. **Risiko:** rendah (aditif, tidak mengubah kontrak pemanggil).

### U8. Konfigurasi (di luar izin — hanya catatan)

Bukan usulan perubahan, tapi **penghalang**: `VITE_API_URL` di `.env.local` dan proxy di `vite.config.ts` menunjuk `8080`, serta tanpa `/v1`. Selama ini tidak diperbaiki, **semua** perubahan di atas tidak akan berfungsi. Kedua file itu di luar cakupan izin `src/types`+`src/services`, jadi saya hanya menandai.

---

## 1. Hal yang harus kamu verifikasi sendiri

1. **Nilai `CORS_ALLOWED_ORIGINS`** di `.env` backend yang kamu jalankan — saya tidak boleh membacanya. Pastikan memuat origin frontend (`http://localhost:5173` saat dev) atau masih `*`.
2. **`APP_URL`** di `.env` backend — menentukan host pada `image_url`. Kalau salah, gambar produk menunjuk host yang keliru.
3. **Zona waktu timestamp.** **SUDAH DIVERIFIKASI (2026-11-04).** `config/app.php` → `timezone = 'UTC'` dan tidak ada konversi per-model, jadi `toIso8601String()` mengirim `+00:00`. Hasil uji nyata: `expires_at` = `2026-12-04T10:47:49+00:00`, `created_at` = `2026-11-04T10:47:49+00:00`. Artinya **contoh `+07:00` di `docs/api.md` backend tidak akurat** — kode mengirim UTC. Frontend cukup mem-parse ISO-8601 dan mengonversi ke `Asia/Jakarta` saat menampilkan; jangan hard-code offset.
4. **Apakah `throttle:api` bawaan Laravel juga aktif** pada grup `api`. `vendor/` tidak ada sehingga tidak bisa `route:list`. Batas eksplisit (`customer-*`) sudah pasti; tambahan bawaan tidak.
5. **Nilai `IMAGE_DISK`** (`public` atau `r2`) — menentukan bentuk URL gambar.
6. **Apakah `delivery_area_id` cabang sudah diisi** di data yang kamu pakai. Bila belum, fitur delivery tidak bisa diuji (seeder tidak mengisinya).
7. **Nomor HP uji dalam format `08…`**, bukan `+62…`, untuk `POST /orders`.

## 2. Pertanyaan untuk tim backend

1. **Endpoint detail produk** tidak ada. Apakah akan ditambahkan `GET /api/v1/products/{id}`, atau frontend cukup memakai data dari daftar?
2. **Login berbasis nomor HP, tanpa email.** Apakah ini final? Jika frontend ingin email, siapa yang menambah?
3. **`customer_phone` pada `POST /orders` tidak dinormalisasi** (regex `^08…`), sementara register/login menormalkan `+62`. Apakah ketidakseragaman ini disengaja? Frontend akan menormalkan sendiri — tolong konfirmasi format yang dianggap kanonik.
4. **`Idempotency-Key` per `(branch_id, key)`** → retry dengan key yang sama tetapi ganti cabang akan membuat order **baru**. Apakah sesuai harapan?
5. **Belum ada endpoint pembatalan order oleh customer.** Apakah akan ada, atau tetap hanya lewat staf?
6. **Reset password customer belum ada.** Bagaimana alur yang diharapkan untuk MVP frontend?
7. **`supports_delivery=false` pada data seed.** Apakah seeder akan diisi `delivery_area_id`, supaya QA bisa menguji delivery tanpa setup manual?
8. **Jam buka default 09:00–21:00 (Asia/Jakarta).** Apakah QA perlu menyesuaikan jam mesin/server agar `POST /orders` bisa diuji di luar jam itu?
9. **Format `etd`** diteruskan apa adanya dari Biteship. Apakah ada format kontrak yang dijanjikan, atau bebas?
10. **Apakah ada rencana menambah `links` pada pagination** (`/me/orders`) agar konsisten dengan konvensi Laravel?

## 3. Rekomendasi urutan implementasi

1. **Perbaiki konfigurasi koneksi dulu** (`VITE_API_URL` → `http://127.0.0.1:8000/api/v1`; proxy Vite → `:8000`). Tanpa ini tidak ada yang bisa diuji. *(Di luar cakupan izin — perlu persetujuanmu.)*
2. **Tambahkan lapisan pemetaan di `src/services/*`** tanpa mengubah komponen: definisikan tipe `Api*` (bentuk backend) + fungsi `mapProduct`, `mapCustomer`, `mapOrder`. Ini menjaga komponen tetap stabil selama transisi.
3. **`productService`**: tambah `branchId`, buang pembungkus `products`, map field. Uji di `/menu` dengan `VITE_USE_MOCK=false`.
4. **`authService` + `types/auth.ts`**: ganti ke `phone`, map `customer`→`user`, tambah `register()`. Perhatikan migrasi `localStorage` (`pf_session`) agar sesi format lama tidak merusak aplikasi.
5. **`api/client.ts`**: simpan `errors` di `ApiError` supaya pesan validasi tampil. *(Butuh persetujuan — di luar `types`/`services`.)*
6. **`orderService` + `types/order.ts`**: payload baru + `Idempotency-Key` + `quote()` + `getByToken()`.
7. **Baru setelah itu** sesuaikan `CheckoutView.vue` (branch, fulfillment, area, kurir, redirect ke `payment_url`). Ini menyentuh `views/` sehingga **perlu izin terpisah**.
8. **Terakhir:** halaman status pesanan (`GET /orders/{token}`) dan riwayat (`/me/orders`).

---

**Menunggu persetujuanmu sebelum mengubah file apa pun.** Saat ini satu-satunya file yang dibuat adalah `docs/API_DOCUMENTATION.md` ini; `src/`, `package.json`, dan seluruh config tidak disentuh.
