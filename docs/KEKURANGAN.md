# Pizza Fuzta — Fitur dan kekurangan untuk UMKM kuliner

**Rekomendasi: mulai uji coba di satu outlet.** Kasir, dapur, dan stok sudah terhubung. Sebelum menjadi sistem utama, pastikan transaksi tetap bisa ditelusuri saat internet, pembayaran, atau pengiriman bermasalah.

## Fitur yang sudah tersedia

| Area | Kemampuan saat ini |
|---|---|
| Kasir dan dapur | Makan di tempat, bawa pulang, varian, topping, tunai, QRIS, struk, pembatalan, antrean dan status pesanan secara langsung |
| Kas dan cabang | Buka dan tutup shift, kas masuk dan keluar, rekonsiliasi, akses staf per cabang, persetujuan dan jejak audit |
| Stok dan resep | Konversi satuan, reservasi dan pemakaian bahan, opname, bahan terbuang, transfer antarcabang dan peringatan stok minimum |
| Pembelian | Data pemasok, pesanan pembelian, penerimaan bahan dan riwayat harga |
| Pelanggan | Web dan Android, pemesanan tamu atau akun, ambil di outlet, pengiriman, pelacakan status, notifikasi dan pesan ulang |
| Pembayaran dan pengiriman | Integrasi DOKU dan Biteship, penanganan pembayaran terlambat dan pencatatan pengembalian dana |
| Laporan | Penjualan harian dan per produk, shift, aktivitas stok dan estimasi margin berdasarkan biaya bahan |

## P0 — Tuntaskan sebelum mengaktifkan layanan terkait

- [ ] **Outlet.** Gunakan harga, resep dan stok awal yang sudah disetujui. Uji printer fisik, kasir dan layar dapur di setiap cabang saat pesanan masuk bersamaan.
- [ ] **Internet putus.** POS belum mendukung transaksi offline penuh. Latih staf mencatat pesanan darurat dan memasukkannya kembali tanpa transaksi ganda.
- [ ] **Pemulihan data.** Uji pemulihan dari cadangan di luar server. Cocokkan pesanan, pembayaran dan stok, lalu pastikan peringatan kegagalan diterima penanggung jawab.
- [ ] **Pembayaran online.** Uji DOKU di sandbox untuk pembayaran sukses, kedaluwarsa, terlambat dan notifikasi ganda. Refund online masih manual. Cocokkan bukti pengembalian dana dengan catatan Fuzta.
- [x] **Pengiriman.** Pesanan delivery baru memerlukan konfigurasi DOKU. Bayar di kasir hanya tersedia untuk pickup pada checkout pelanggan.
- [ ] **Kurir.** Uji Biteship di area tiap cabang. Batasi pilihan berdasarkan waktu antar makanan siap santap dan siapkan prosedur saat kurir gagal dipesan setelah pelanggan membayar.


- [ ] **Jam sibuk.** Simulasikan dua kasir menjual stok terakhir bersamaan. Pastikan stok tidak negatif dan dapur tidak menerima pesanan ganda.
- [ ] **Gangguan pembayaran.** Putuskan koneksi setelah transaksi dikirim. Saat dipulihkan, nomor pesanan tetap sama dan pelanggan hanya ditagih sekali.
- [ ] **Tutup shift.** Cocokkan uang tunai, QRIS, pembatalan dan refund dengan laporan. Telusuri setiap selisih sebelum membuka cabang berikutnya.
- [ ] **Android.** Sebelum distribusi publik, pisahkan konfigurasi pengujian dari produksi, gunakan kunci rilis dan uji pemulihan checkout di perangkat fisik.

## Daftar pengembangan per modul

P1 diprioritaskan setelah pilot. P2 dipilih sesuai pola penggunaan outlet. Kotak kosong menandai pekerjaan yang perlu diperiksa atau diselesaikan. Jika fiturnya sudah ada, uji alurnya sebelum membuat tugas pengembangan baru.


### Kasir dan layanan meja

- [x] **P1** Simpan dan lanjutkan pesanan tanpa kehilangan varian, topping atau catatan.
- [x] **P1** Gabungkan tunai dan QRIS statis untuk satu tagihan.
- [x] **P1** Sediakan pintasan menu terlaris dan pencarian cepat.
- [x] **P1** Buka WhatsApp dengan isi struk lunas untuk dikirim kasir atas permintaan pelanggan.
- [ ] **P2** Pisahkan tagihan berdasarkan orang atau item.
- [ ] **P2** Tampilkan denah meja, status terisi dan perpindahan meja.

### Ketahanan saat internet terputus

- [x] **P1** Tampilkan status koneksi dan simpan draf setelah muat ulang di tab dan shift yang sama.
- [ ] **P1** Jika gangguan sering terjadi, izinkan transaksi tunai offline dengan nomor unik.
- [ ] **P1** Tampilkan antrean sinkronisasi, transaksi gagal dan tombol coba lagi tanpa duplikasi.
- [ ] **P1** Rekonsiliasi konflik stok dan pembayaran antarperangkat setelah koneksi pulih.

### Pembayaran dan pengiriman

- [x] **P1** Owner dapat mencatat refund yang sudah dilakukan dengan nomor referensi dan foto bukti opsional.
- [ ] **P2** Pertimbangkan antrean refund bertahap bila pencatatan sederhana sudah tidak memadai.
- [ ] **P1** Cocokkan transaksi dengan dana masuk, biaya penyedia dan refund. Tandai selisih untuk diperiksa.
- [ ] **P1** Tetapkan radius dan batas waktu antar per cabang. Gunakan koordinat bila diperlukan untuk kurir instan.
- [x] **P1** Sediakan pilihan pesan ulang kurir atau catat refund manual jika pengiriman gagal setelah pembayaran.
- [ ] **P2** Evaluasi kurir internal, bayar saat diterima dan integrasi platform pesan antar.

### Dapur

- [x] **P1** Tampilkan timer dan peringatan warna berdasarkan target waktu tiap menu.
- [x] **P1** Beri notifikasi suara untuk pesanan baru dan peringatan bila layar kehilangan koneksi.
- [ ] **P1** Catat waktu setiap tahap dan tampilkan menu yang paling sering terlambat.
- [ ] **P1** Estimasikan waktu selesai berdasarkan antrean dan kapasitas dapur.
- [ ] **P2** Pisahkan antrean per stasiun kerja, misalnya oven dan minuman.

### Persediaan dan produksi

- [x] **P1** Catat nomor batch, tanggal kedaluwarsa dan peringatan bahan mendekati batas pakai.
- [x] **P1** Dahulukan pemakaian batch yang paling cepat kedaluwarsa (FEFO).
- [x] **P1** Catat produksi adonan dari bahan mentah, jumlah porsi yang dihasilkan, sisa dan bahan rusak. Hindari pemotongan bahan dua kali saat pizza terjual.
- [x] **P1** Bandingkan pemakaian menurut resep dengan stok fisik dan kelompokkan penyebab selisih.
- [ ] **P1** Perkirakan tanggal stok habis dan jumlah pemesanan berdasarkan pemakaian serta waktu tunggu pemasok.
- [ ] **P2** Dukung pemindaian barcode saat penerimaan dan opname.

### Pembelian dan pemasok

- [x] **P1** Catat utang per faktur, tanggal jatuh tempo dan pengingat pembayaran. Pengingat tampil di halaman Keuangan.
- [x] **P1** Dukung pembayaran sebagian dan tampilkan saldo terutang.
- [x] **P1** Catat retur bahan rusak beserta koreksi stok dan utang.
- [x] **P1** Lampirkan foto nota pada transaksi pembelian.
- [x] **P1** Bandingkan harga pemasok setelah satuan disetarakan.
- [ ] **P2** Evaluasi mutu bahan dan ketepatan pengiriman tiap pemasok.

### Keuangan dan dashboard pemilik

- [x] **P1** Catat pengeluaran per kategori dan cabang, termasuk biaya berulang serta bukti pembayaran. Hubungkan dengan pergerakan kas agar tidak dihitung dua kali. Biaya berulang dicatat manual setiap kali dibayar.
- [x] **P1** Hitung laba rugi setelah diskon, refund, HPP, gaji, sewa, utilitas dan biaya pembayaran.
- [x] **P1** Pisahkan arus kas dari laba agar pembelian tempo dan pembayaran utang terbaca dengan benar.
- [x] **P1** Tampilkan margin per menu dan laba per cabang. Tandai data biaya bahan yang belum lengkap.
- [x] **P1** Ringkas omzet, jumlah transaksi, rata-rata belanja dan perubahan dibanding periode sebelumnya.
- [x] **P1** Tampilkan peringatan stok, kedaluwarsa, tagihan pemasok, persetujuan, transfer dan shift dengan tautan tindakan di ringkasan owner.
- [ ] **P1** Tambahkan penanda selisih kas, kenaikan harga pemasok dan refund tertunda bila dibutuhkan.
- [x] **P1** Ekspor laporan keuangan ke Excel per cabang dan periode.
- [ ] **P2** Hitung titik impas dan petakan menu berdasarkan popularitas serta margin.

### Karyawan dan akses

- [ ] **P1** Buat peran supervisor dengan batas persetujuan dan izin khusus cabang.
- [ ] **P1** Sediakan pergantian kasir dengan PIN pribadi dan riwayat petugas setiap transaksi.
- [ ] **P2** Tambahkan jadwal, absensi masuk dan keluar serta rekap keterlambatan.
- [ ] **P2** Rekap kinerja, insentif dan penggajian bila dibutuhkan.

### Pelanggan dan pembelian ulang

- [ ] **P1** Uji pemesanan melalui QR per meja dengan identitas cabang dan meja yang benar.
- [ ] **P1** Tambahkan keanggotaan, saldo poin, penukaran hadiah dan pembalikan poin saat refund.
- [ ] **P1** Atur voucher, promo pelanggan baru dan ulang tahun dengan masa berlaku serta batas penggunaan.
- [ ] **P1** Buat paket bundel yang tetap mengurangi stok tiap komponen.
- [ ] **P1** Kumpulkan rating dan ulasan setelah pesanan selesai.
- [ ] **P2** Tambahkan menu favorit dan jadwal pengambilan atau pengiriman.
- [ ] **P2** Uji program referral dan ukur pembelian ulang setelah biaya promosi.

### AI dan analitik

- [ ] **P2** Uji prediksi penjualan harian per cabang terhadap rata-rata historis sederhana.
- [ ] **P2** Terjemahkan ramalan penjualan menjadi kebutuhan bahan dan saran pembelian yang disetujui pemilik.
- [ ] **P2** Tandai pola void, refund dan selisih kas yang tidak biasa untuk diperiksa.
- [ ] **P2** Buat ringkasan bisnis harian dan rekomendasi menu dengan angka sumber yang bisa ditelusuri.
- [ ] **P2** Validasi analisis sentimen ulasan dan jawaban chatbot sebelum digunakan pelanggan.

## Ukuran keberhasilan pilot 30 hari

Target awal berikut perlu disepakati bersama pemilik outlet.

| Indikator | Target usulan |
|---|---|
| Pesanan hilang, transaksi ganda, pembayaran gagal tanpa terdeteksi | 0 kejadian |
| Transaksi berhasil | Minimal 99,5% |
| Input sederhana dan waktu tampil di dapur | Maksimal 30 detik dan 5 detik saat koneksi normal |
| Akurasi stok bahan utama | Minimal 98% |
| Tutup shift | Maksimal 5 menit tanpa selisih kas yang tidak terjelaskan |
| Pelatihan dasar dan kepuasan staf | Maksimal 2 jam dan minimal 4 dari 5 |
| Pencadangan sesuai jadwal | 100% berhasil |
| Transaksi yang tercatat di Fuzta | Minimal 95% |

## Dasar penilaian

Pembaruan lokal 21 Desember 2026. Tanda centang menunjukkan implementasi lokal. Uji lapangan dan penyedia masih terpisah. Lihat [hasil uji dan prosedur pilot](operations/pilot-checklist.md).

Ringkasan tinjauan kode dan dokumentasi pada [commit 7d41f27](https://github.com/luthfihalimii/fuzta-project/tree/7d41f272e3fbfc488e6d2e9a8570b252ac283df8). Pengujian langsung di outlet belum dilakukan dalam tinjauan ini. Modul AI perlu divalidasi dengan data outlet sebelum rekomendasinya dijadikan dasar pembelian.

[Catatan uji lokal](https://github.com/luthfihalimii/fuzta-project/blob/7d41f27/docs/operations/pilot-checklist.md) · [Referensi teknis](https://github.com/luthfihalimii/fuzta-project/blob/7d41f27/docs/referensi-teknis.md) · [Alur checkout](https://github.com/luthfihalimii/fuzta-project/blob/7d41f27/app/Modules/Ordering/Http/Controllers/Api/CheckoutController.php)
