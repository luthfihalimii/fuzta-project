# Pizza Fuzta Android

Aplikasi Flutter untuk pemesanan tamu dan pelanggan terdaftar. Katalog dan foto berasal dari cabang aktif di Laravel. Pesanan terakhir dan permintaan yang belum pasti disimpan terenkripsi di perangkat. Keranjang tersimpan per cabang pilihan dan dipisahkan menurut akun atau sesi tamu. Masuk atau keluar mengganti keranjang aktif. Pindah cabang saat keranjang berisi memerlukan konfirmasi.

## Pengembangan

Gunakan Flutter 3.47.6, Dart 3.13.5 dan Android SDK. Jalankan dari direktori mobile.

```sh
flutter pub get
flutter analyze
flutter test
flutter run --dart-define=API_URL=http://10.0.2.2:8000/api/v1
flutter build apk --debug
```

Untuk emulator, jalankan Laravel lokal di port 8000 dengan database pengujian yang memiliki cabang dan produk aktif. HTTP hanya diizinkan pada build debug ke 10.0.2.2 atau 127.0.0.1. Pada perangkat fisik gunakan URL HTTPS dengan akhiran /api/v1.

**Tanpa API_URL, aplikasi memakai https://panel.pizzafuzta.biz.id/api/v1 dan tombol Buat pesanan mengirim pesanan nyata.** Gunakan API staging untuk uji transaksi. Pasang pembaruan Laravel yang menyertakan subtotal dalam respons checkout/quote. Selama server lama belum mengirim subtotal, aplikasi menandai total sebagai estimasi.

APK debug berada di `build/app/outputs/flutter-apk/app-debug.apk`. Aplikasi membuka invoice HTTPS lewat browser dan memeriksa status terbaru saat kembali. Jika koneksi putus setelah kirim, gunakan Pulihkan pesanan agar kunci dan isi permintaan tetap sama.

## Akun dan pesanan

Profil mendukung pendaftaran, login dengan nomor HP, pemulihan kata sandi lewat kode email, perubahan nama, alamat pengiriman dan logout. Sesi disimpan terenkripsi. Jika sesi habis, masuk kembali dengan akun yang sama untuk memulihkan pesanan.

Riwayat akun menampilkan pesanan dari perangkat mana pun. Pesan lagi menampilkan harga dan ketersediaan terkini di cabang pilihan sebelum menambahkan item. Pesanan tamu tetap terpisah. Untuk akun terdaftar, ikon lonceng membuka riwayat notifikasi. Ketuk notifikasi untuk menandainya sudah dibaca dan membuka detail pesanan.

## Pembaruan pesanan

Jalankan migrasi Laravel dan `php artisan queue:work` sebelum menguji aplikasi. Tanpa konfigurasi tambahan, beranda akun mengambil ringkasan tiap 40 detik. Detail pesanan terbuka diperbarui tiap 15 detik dan saat aplikasi kembali aktif. Timer pembayaran memakai waktu perangkat. Status pembayaran selalu mengikuti Laravel.

Untuk Reverb aktifkan `BROADCAST_CONNECTION=reverb` dan jalankan `php artisan reverb:start`. Tambahkan `REVERB_URL` berbentuk `wss://host/app/kunci-publik` pada konfigurasi build. Untuk FCM daftarkan aplikasi Android `id.pizzafruzta.pizza_fruzta` dan isi `FIREBASE_API_KEY`, `FIREBASE_APP_ID`, `FIREBASE_SENDER_ID`, `FIREBASE_PROJECT_ID` dari konfigurasi aplikasi Android. Gunakan file JSON di luar repo berisi nilai string untuk masing-masing variabel dan `API_URL` staging. Jalankan `flutter build apk --debug --dart-define-from-file=/path/to/mobile.json`. Hanya server yang menerima `FCM_PROJECT_ID` dan `FCM_CREDENTIALS_PATH`. Jangan sertakan service account atau secret Reverb dalam aplikasi.

Uji di perangkat dengan izin notifikasi. Ubah status pesanan staging dari dapur, buka notifikasi saat aplikasi di latar belakang dan setelah aplikasi ditutup, lalu logout dan pastikan akun berikutnya tidak menerima detail akun lama.

## Beta Android 0.4.0

Pengaturan build ada di direktori `config`. Untuk staging, salin `staging.example.json` ke `staging.local.json` dan ganti alamat contoh dengan API HTTPS staging. File lokal diabaikan Git. Semua nilai build dapat dibaca dari APK. Gunakan hanya konfigurasi publik.

```sh
flutter run --dart-define-from-file=config/development.json
flutter build apk --debug --dart-define-from-file=config/staging.local.json
flutter build apk --release --target-platform android-arm64 --dart-define-from-file=config/production.json
```

Build ARM64 untuk pengujian internal memakai kunci debug. Siapkan kunci distribusi terpisah sebelum rilis Play Store. Aplikasi membuka invoice aktif pada HTTPS port 443 untuk `PAYMENT_DOMAIN` dan subdomainnya. Nilai awal mengikuti integrasi DOKU. Konfirmasikan domain URL checkout yang dikembalikan penyedia saat uji staging.

### Saat jaringan terganggu

- Katalog publik terakhir disimpan terenkripsi per alamat API. Aplikasi hanya menampilkannya jika cocok dengan cabang keranjang. Harga tersimpan sebagai referensi. Checkout memerlukan koneksi dan perhitungan Laravel.
- Foto katalog menggunakan cache memori terbatas. Setelah aplikasi ditutup, foto yang tidak dapat dimuat akan menampilkan logo.
- Setelah gangguan koneksi, timeout atau respons server 5xx, pemuatan katalog diulang saat aplikasi aktif setelah 5, 10, 20, 40 lalu setiap 60 detik. Membuka kembali aplikasi juga memicu pemeriksaan. Transaksi tidak dikirim ulang otomatis.
- Untuk uji pemulihan di staging, hentikan aplikasi setelah server menerima checkout dan sebelum respons tiba. Buka lagi dengan akun yang sama dan pilih **Pulihkan pesanan**. Periksa bahwa nomor pesanan tetap sama, kasir hanya melihat satu transaksi dan layar dapur baru menampilkan pesanan setelah pembayaran berhasil.
