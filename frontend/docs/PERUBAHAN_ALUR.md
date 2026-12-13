# Perubahan alur pemesanan (penyederhanaan UI/UX)

Tujuan: pembeli bisa dari menu sampai pesanan dibuat tanpa mendaftar dan tanpa banyak langkah.
Tampilan (warna, font, radius, komponen) tetap mengikuti design system.

## Sebelum
Beranda -> Menu -> atur ukuran/topping -> **halaman Keranjang** -> **wajib login/daftar** -> Checkout
(pilih cabang, ambil/diantar, cari area, pilih kurir, isi penerima) -> halaman Sukses -> halaman Lacak.

## Sesudah
Menu -> Tambah -> **Checkout satu halaman** -> **Status pesanan** (sekaligus "pesanan diterima").

| Perubahan | Di mana |
|---|---|
| Cabang + Ambil/Diantar dipilih sekali, di bawah header | `stores/branch.ts`, `components/layout/OrderModeBar.vue` |
| Menu mengikuti cabang terpilih; pindah cabang mengosongkan keranjang (dengan konfirmasi) | `MenuView.vue`, `OrderModeBar.vue` |
| Produk tanpa pilihan: Tambah sekali ketuk, lalu stepper di kartu | `ProductCard.vue` |
| Jumlah di sheet pilihan ukuran/topping kini benar-benar dipakai (sebelumnya selalu 1) | `ProductOptionsModal.vue` |
| Halaman Keranjang diganti bar melayang "Lihat pesanan" | `components/cart/CartBar.vue`, `App.vue` |
| Item diedit langsung di Checkout | `CheckoutView.vue` |
| Checkout tanpa login (tamu); nama & HP diingat di perangkat (`pf_contact`) | `CheckoutView.vue`, `utils/contact.ts`, `router/index.ts` |
| Kurir termurah dipilih otomatis; "Ganti kurir" opsional; ongkir dihitung ulang saat jumlah berubah | `composables/useDeliveryQuote.ts` |
| Sukses + Lacak jadi satu layar (bayar, bagikan tautan, ajakan daftar SETELAH pesanan) | `OrderStatusView.vue` |
| Indikator 4 langkah dihapus | `StepIndicator.vue` dihapus |
| Beranda dipendekkan: Hero -> Menu terlaris -> Cara pesan -> Keunggulan -> CTA | `HomeView.vue` |
| Header: tamu hanya melihat "Masuk"; menu hamburger dihapus | `Header.vue` |
| 401 di halaman publik (mis. checkout) tidak lagi melempar ke login | `main.ts` |
| Tab navigasi: Beranda, Menu, Cara pesan, lalu Pesanan saya (login) / Lacak pesanan (tamu, token disimpan permanen di perangkat: `pf_last_token`) | `Header.vue`, `stores/order.ts` |
| Bar cabang/mode di luar header sticky agar header di HP tidak terlalu tinggi; dropdown menutup saat klik di luar | `Header.vue`, `OrderModeBar.vue` |
| Tombol "Buat pesanan" nonaktif saat cabang tutup (backend pasti menolak) | `CheckoutView.vue` |
| Quote ongkir dikirim tanpa token supaya sesi login yang kedaluwarsa tidak menggagalkannya | `services/orderService.ts` |

## Dihapus
`views/CartView.vue`, `views/SuccessView.vue`, `components/common/StepIndicator.vue`,
`components/checkout/OrderSummaryCard.vue`. Rute `/cart` dan `/success` tetap ada sebagai redirect
supaya tautan lama tidak rusak.

## Hal yang perlu dicek bersama backend
- `POST /orders` dan `POST /checkout/quote` harus menerima permintaan **tanpa** bearer token (sesuai PRD: auth opsional).
- Riwayat pesanan (`/me/orders`) hanya ada untuk yang login; pembeli tamu melacak lewat tautan `/orders/:token`.
- Pengiriman masih bergantung pada kredensial Biteship; tanpa itu pembeli tetap bisa memakai Ambil sendiri.
