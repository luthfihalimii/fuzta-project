# Kebijakan Keamanan

## Melaporkan kerentanan

Jangan melaporkan celah keamanan lewat issue publik.

Gunakan fitur pelaporan privat GitHub:
https://github.com/luthfihalimii/fuzta-project/security/advisories/new

Sertakan langkah reproduksi, dampak yang mungkin terjadi, dan saran perbaikan bila ada.
Laporan akan ditanggapi secepatnya oleh pemilik repositori.

## Cakupan

Repositori ini terhubung ke aplikasi produksi Pizza Fuzta. Temuan pada area berikut diprioritaskan:

- Autentikasi dan otorisasi pengguna
- Kebocoran secret, kunci API, atau kredensial database
- Injeksi SQL, XSS, dan celah pada endpoint `/api/v1`
- Akses tidak sah ke data stok, transaksi, dan keuangan

## Praktik keamanan repositori

- Branch `main` dilindungi ruleset: pull request, approval, dan CI hijau wajib sebelum merge.
- Secret scanning dan push protection aktif untuk mencegah kredensial ter-commit.
- Dependabot memantau dependensi yang rentan dan membuka pull request pembaruan.
- CodeQL memindai kode JavaScript/TypeScript dan workflow GitHub Actions.
