# Pizza Fuzta

Pizza Fuzta membantu pelanggan memesan pizza lewat web atau aplikasi Android. Di dua cabang, staf menggunakan sistem yang sama untuk menerima pesanan di kasir, menyiapkan pesanan di dapur, memantau stok, dan melihat laporan penjualan.

## Menjalankan aplikasi staf

Siapkan PHP 8.3+ dengan ekstensi `pdo_pgsql`, `mbstring`, `xml`, `curl`, dan `zip`, serta Composer 2, PostgreSQL 16+, dan Bun 1.4.

Dari folder utama proyek, jalankan perintah berikut untuk instalasi pertama.

```bash
composer install
bun install --frozen-lockfile
cp -n .env.example .env
php artisan key:generate
createdb pizza_fruzta
```

Di `.env`, sesuaikan `DB_USERNAME` dan `DB_PASSWORD` dengan akun PostgreSQL lokal yang memiliki database `pizza_fruzta`. Lalu buat tabel, isi data contoh, dan jalankan Laravel.

```bash
php artisan migrate --seed
bun run build
php artisan serve
```

Buka [halaman login staf](http://127.0.0.1:8000/login). Untuk mencoba akun pemilik, gunakan email `owner@pizzafruzta.test` dan kata sandi `password`. Akun ini hanya untuk pengembangan lokal.

Untuk melihat perubahan pesanan secara langsung di kasir dan dapur, jalankan `php artisan reverb:start` dan `php artisan queue:work` di dua terminal terpisah.

## Menjalankan web pelanggan (opsional)

Biarkan Laravel berjalan. Buka terminal baru dari folder utama proyek.

```bash
cd frontend
bun install --frozen-lockfile
cp -n .env.example .env.local
```

Di `frontend/.env.local`, atur `VITE_USE_MOCK=false` dan `VITE_API_URL=/api/v1` agar web memakai data dari Laravel. Untuk mencoba tampilan dengan data contoh tanpa backend, gunakan `VITE_USE_MOCK=true`.

Jalankan `bun run dev` dari folder `frontend`, lalu buka alamat yang muncul di terminal.

## Panduan lainnya

- [Aplikasi Android](mobile/README.md)
- [Dokumentasi API](docs/api.md)
- [Akun demo, pengujian, integrasi, dan operasional](docs/referensi-teknis.md)
