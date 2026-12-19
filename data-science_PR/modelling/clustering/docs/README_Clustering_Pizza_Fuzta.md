# Clustering Produk Pizza Fuzta

Dokumentasi ini menjelaskan pipeline **feature engineering dan clustering produk Pizza Fuzta**. Tujuannya adalah mengelompokkan produk berdasarkan kemiripan pola penjualan agar tim dapat memahami karakteristik produk dan menyusun kandidat tindak lanjut operasional.

Metode yang digunakan merupakan **unsupervised learning**. Tidak terdapat label target, sehingga proses clustering ini tidak menggunakan pembagian data training dan testing seperti supervised learning.

## 1. Ruang lingkup

Pipeline pada repository terdiri dari tiga notebook:

| Notebook                                            | Fungsi                                                                                                                   |
| --------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| `FE_Klaster_Produk_Periodik_Historis.ipynb`         | Membentuk fitur produk menggunakan transaksi aktual pada periode historis bersama.                                       |
| `FE_Klaster_Produk_Periodik_Dummy.ipynb`            | Membentuk fitur pada skenario yang memasukkan data dummy untuk eksplorasi/sensitivitas.                                  |
| `Modeling_Klaster_Produk_Periodik_PostgreSQL.ipynb` | Memilih jumlah cluster, membandingkan algoritma, mengevaluasi stabilitas, membentuk profil cluster, dan menyimpan hasil. |

Lokasi notebook:

```text
modelling/
└── clustering/
    ├── docs/
    │   └── README_Clustering_Pizza_Fuzta.md
    └── notebooks/
        ├── FE_Klaster_Produk_Periodik_Historis.ipynb
        ├── FE_Klaster_Produk_Periodik_Dummy.ipynb
        └── Modeling_Klaster_Produk_Periodik_PostgreSQL.ipynb
```

## 2. Sumber data

Kedua notebook Feature Engineering mengambil data langsung dari PostgreSQL, bukan membaca ulang CSV transaksi mentah.

| Data                      | Tabel PostgreSQL            |
| ------------------------- | --------------------------- |
| Transaksi                 | `mart.stg_transaksi_bersih` |
| Referensi harga produk    | `mart.stg_harga_produk`     |
| Referensi komposisi combo | `mart.stg_harga_combo`      |

Notebook mengimpor `engine` dari `config/database.py` pada root proyek. Karena itu, jalankan notebook dalam environment yang memiliki akses ke root proyek dan konfigurasi koneksi PostgreSQL yang valid.

Baris dummy dikenali dari nilai `sumber_data` yang diawali dengan `Dummy`. Notebook historis mengeluarkan baris dummy dari analisis, sedangkan notebook dummy memasukkan data aktual dan dummy sesuai batas periode yang ditentukan.

## 3. Periode dan skenario analisis

### 3.1 Skenario historis

Konfigurasi notebook historis:

- Tanggal mulai: `2025-07-30`.
- Tanggal akhir: `2026-07-09`.
- Menggunakan transaksi aktual pada periode bersama kedua outlet.
- Baris dummy dikeluarkan meskipun sudah terdapat pada tabel staging.
- Output disimpan pada `data/features/clustering/historical/`.

### 3.2 Skenario dummy

Konfigurasi notebook dummy:

- Tanggal mulai: `2025-07-30`.
- Tanggal akhir: `2026-12-12`.
- Memasukkan transaksi aktual dan dummy sesuai label `sumber_data`.
- Batas sumber yang divalidasi notebook: Karah menggunakan data aktual sampai 31 Oktober 2026 dan dummy mulai 1 November 2026; Medokan menggunakan data aktual sampai 9 Juli 2026 dan dummy mulai 10 Juli 2026.
- Output disimpan pada `data/features/clustering/dummy/`.

Skenario dummy merupakan eksplorasi/sensitivitas dan bukan representasi seluruhnya transaksi aktual. Periode akhirnya juga berbeda dari skenario historis, sehingga perbedaan hasil tidak boleh ditafsirkan sebagai dampak dummy semata.

## 4. Feature Engineering

Notebook FE melakukan proses utama berikut:

1. Membaca transaksi, referensi harga, dan referensi combo dari PostgreSQL.
2. Memfilter data berdasarkan periode dan skenario yang dipilih.
3. Mengidentifikasi transaksi dummy melalui `sumber_data`.
4. Mem-parsing daftar produk dan kuantitas pada transaksi.
5. Menguraikan paket combo menjadi produk penyusunnya.
6. Mengagregasi penjualan per produk.
7. Membentuk fitur volume, frekuensi, harga, pola keranjang, kanal, outlet, waktu pembelian, konsistensi, dan tren.
8. Mengecualikan produk yang tidak memenuhi ambang minimum.
9. Melakukan imputasi nilai kosong, transformasi log untuk fitur yang memenuhi kriteria skewness, seleksi korelasi, dan standardisasi.
10. Menjalankan validasi dan menyimpan hasil feature engineering.

### 4.1 Parameter utama pada notebook FE

| Parameter          | Nilai pada notebook | Keterangan                                 |
| ------------------ | ------------------: | ------------------------------------------ |
| `TGL_MULAI`        |        `2025-07-30` | Awal periode analisis.                     |
| `TGL_AKHIR_UTAMA`  |        `2026-07-09` | Akhir periode historis.                    |
| `TGL_AKHIR_DUMMY`  |        `2026-12-12` | Akhir periode skenario dummy.              |
| `MIN_QTY`          |                `30` | Ambang minimum total kuantitas produk.     |
| `MIN_HARI_TERJUAL` |                `10` | Ambang minimum jumlah hari produk terjual. |
| `JENDELA_TREN`     |                `90` | Jendela perhitungan tren.                  |
| `BATAS_SKEW_LOG`   |               `1.0` | Ambang skewness untuk transformasi log.    |
| `BATAS_KORELASI`   |              `0.90` | Ambang korelasi untuk seleksi fitur.       |

Jumlah fitur akhir dapat berubah mengikuti data dan hasil seleksi fitur. Kategori dan ukuran produk digunakan sebagai metadata untuk interpretasi, bukan sebagai fitur clustering.

### 4.2 Output Feature Engineering

Skenario historis menghasilkan file pada `data/features/clustering/historical/`, sedangkan skenario dummy menghasilkan file pada `data/features/clustering/dummy/`.

| File                       | Isi                                                                                              |
| -------------------------- | ------------------------------------------------------------------------------------------------ |
| `menu_harian.csv`          | Agregasi penjualan harian per outlet dan produk.                                                 |
| `produk_fitur_full.csv`    | Informasi dan fitur seluruh produk, termasuk status kelayakan clustering.                        |
| `produk_fitur_klaster.csv` | Matriks fitur terpilih yang telah diproses dan distandardisasi; menjadi input notebook modeling. |
| `produk_dikecualikan.csv`  | Produk yang tidak memenuhi kriteria beserta alasan pengecualiannya.                              |
| `scaler_produk.joblib`     | Scaler dan informasi fitur yang digunakan.                                                       |
| `periode.json`             | Metadata mode, periode, jumlah transaksi, jumlah baris dummy, dan jumlah produk.                 |

## 5. Modeling Clustering

Notebook `Modeling_Klaster_Produk_Periodik_PostgreSQL.ipynb` menggunakan output FE historis sebagai input utama. Notebook memeriksa indeks produk, nilai kosong/tak hingga, kesesuaian periode, serta metadata mode sebelum menjalankan eksperimen.

### 5.1 Konfigurasi dan proses

Beberapa pengaturan utama pada notebook:

- `RANDOM_STATE = 42`.
- `K_RANGE = range(2, 9)`.
- `K_PILIH_MIN = 3` dan `K_PILIH_MAX = 7` untuk kandidat pemilihan otomatis.
- `MIN_UKURAN_CLUSTER = 3`.
- `N_INIT = 100`.
- `N_SEED = 20`.
- `N_BOOT = 100`.
- `PISAH_PENCILAN = False` pada konfigurasi yang tersedia.

Tahapan modeling meliputi:

1. Memuat matriks fitur hasil FE historis.
2. Memvalidasi data dan metadata periode.
3. Mengidentifikasi produk ekstrem sesuai aturan notebook.
4. Mengevaluasi beberapa nilai jumlah cluster (`k`).
5. Membandingkan empat algoritma: K-Means, Agglomerative Hierarchical Clustering (Ward), Gaussian Mixture Model (GMM diagonal), dan K-Medoids (PAM).
6. Mengevaluasi kualitas cluster dan stabilitas hasil melalui seed serta bootstrap.
7. Membentuk profil cluster dan interpretasi karakteristik produk.
8. Menghasilkan visualisasi PCA dan kandidat tindak lanjut bisnis.
9. Menyimpan tabel, grafik, dan model artifact.

DBSCAN tidak termasuk dalam perbandingan final pada notebook ini.

### 5.2 Metrik evaluasi

| Metrik                  | Interpretasi umum                                                     |
| ----------------------- | --------------------------------------------------------------------- |
| Inertia / Elbow         | Membantu melihat perubahan inertia untuk beberapa nilai `k`.          |
| Silhouette Score        | Semakin tinggi umumnya semakin baik pemisahan dan kekompakan cluster. |
| Davies-Bouldin Index    | Semakin rendah umumnya semakin baik.                                  |
| Calinski-Harabasz Index | Semakin tinggi umumnya semakin baik.                                  |
| ARI antar-seed          | Mengukur kesamaan hasil pada inisialisasi acak berbeda.               |
| ARI bootstrap           | Mengukur konsistensi hasil pada pengambilan sampel ulang.             |
| ARI antar-model         | Mengukur kesamaan hasil pengelompokan antaralgoritma.                 |

Nomor label cluster antaralgoritma tidak menunjukkan kelompok yang otomatis sama. Interpretasi perlu melihat profil dan anggota cluster, bukan hanya nomor label.

## 6. Hasil eksperimen yang tersedia di repository

Bagian ini merangkum file output yang ada pada arsip proyek yang diperiksa. Angka dapat berubah jika data sumber atau konfigurasi diperbarui.

### 6.1 Perbandingan empat algoritma

Output `data/outputs/clustering/historical/perbandingan_empat_model.csv` mencatat:

| Algoritma       | Jumlah cluster | Silhouette |
| --------------- | -------------: | ---------: |
| K-Means         |              5 |   0.234841 |
| Ward            |              5 |   0.211632 |
| GMM (diag)      |              5 |   0.020644 |
| K-Medoids (PAM) |              5 |   0.232507 |

Pada output tersebut, K-Means memiliki Silhouette tertinggi di antara empat algoritma yang dibandingkan. Namun, nilai Silhouette sekitar 0.235 masih menunjukkan pemisahan cluster yang relatif lemah. Hasil sebaiknya digunakan sebagai segmentasi deskriptif/eksploratif, bukan sebagai kelompok produk yang terpisah secara tegas.

### 6.2 Hasil K-Means pada output yang tersedia

Berdasarkan `metrik_k.csv` dan `ringkasan_cluster.csv`:

- Jumlah produk pada clustering: 52.
- Fitur terpilih: 12.
- Jumlah cluster K-Means pada output: 5.
- Silhouette total: sekitar 0.234841.
- ARI bootstrap pada `k=5`: sekitar 0.604239.
- ARI antar-seed pada `k=5`: sekitar 0.761075.

Stabilitas berbeda antarcluster. Pada output `ringkasan_cluster.csv`, rata-rata stabilitas cluster 5 lebih rendah dibanding cluster lainnya. Oleh karena itu, label cluster perlu ditinjau kembali jika data atau periode analisis berubah.

### 6.3 Interpretasi bisnis

Output profil cluster dapat membantu tim meninjau:

- Produk dengan volume penjualan relatif tinggi.
- Produk yang banyak terjual melalui combo.
- Produk dengan proporsi pesanan online tinggi.
- Produk yang menunjukkan rasio tren penjualan lebih tinggi.
- Produk dengan volume relatif rendah atau pola pembelian berbeda.

Kandidat aksi pada `kandidat_aksi.csv` merupakan bahan pemeriksaan lebih lanjut, bukan keputusan otomatis untuk menghapus produk, menambah stok, atau menetapkan paket. Validasi bisnis tetap memerlukan informasi HPP, margin, waste, stok, biaya kanal, dan masukan pengelola outlet.

## 7. Output Modeling

Notebook modeling menyimpan hasil utama pada `data/outputs/clustering/historical/` dan hasil perbandingan sensitivitas dummy pada `data/outputs/clustering/comparison/` jika uji tersebut berhasil dijalankan.

| File                             | Isi                                                         |
| -------------------------------- | ----------------------------------------------------------- |
| `produk_klaster.csv`             | Label cluster K-Means dan informasi produk/fitur terkait.   |
| `produk_klaster_semua_model.csv` | Label cluster dari algoritma pembanding.                    |
| `perbandingan_empat_model.csv`   | Ringkasan metrik empat algoritma.                           |
| `profil_semua_model.csv`         | Profil fitur cluster dari masing-masing algoritma.          |
| `ari_antar_model.csv`            | Kesamaan hasil antaralgoritma berdasarkan ARI.              |
| `ringkasan_cluster.csv`          | Jumlah anggota, profil, silhouette, dan stabilitas cluster. |
| `kandidat_aksi.csv`              | Kandidat produk untuk ditinjau dari sisi bisnis.            |
| `metrik_k.csv`                   | Metrik evaluasi untuk beberapa nilai `k`.                   |
| `model_klaster.joblib`           | Model dan metadata pendukung untuk penggunaan ulang.        |
| `pemilihan_k.png`                | Visualisasi evaluasi pemilihan jumlah cluster.              |
| `dendrogram.png`                 | Visualisasi hierarki untuk analisis Ward.                   |
| `profil_cluster.png`             | Visualisasi profil cluster.                                 |
| `pca_klaster.png`                | Proyeksi dua dimensi hasil PCA.                             |

File `uji_dummy.csv` berada pada `data/outputs/clustering/comparison/` dan hanya tersedia jika uji sensitivitas dummy berhasil dijalankan.

## 8. Uji sensitivitas dummy

Notebook modeling dapat membaca output FE dummy dari `data/features/clustering/dummy/` untuk membandingkan hasil dengan dan tanpa dummy. Uji ini memiliki pemeriksaan metadata, jumlah baris dummy, serta periode awal.

Periode historis berakhir pada 9 Juli 2026, sedangkan skenario dummy berakhir pada 12 Desember 2026. Karena cakupan tanggal berbeda, perbandingan tersebut mencampur pengaruh penambahan data dummy dan perpanjangan periode. Hasilnya tidak dapat dianggap sebagai pengukuran dampak dummy saja dan tidak digunakan sebagai dasar kesimpulan utama.

Jika metadata atau kondisi kelayakan tidak terpenuhi, notebook akan melewati uji tersebut.

## 9. Cara menjalankan

1. Siapkan environment Python dengan dependensi notebook dan akses ke PostgreSQL.
2. Pastikan `config/database.py` tersedia di root proyek dan koneksi dapat membaca tabel staging yang diperlukan.
3. Jalankan `FE_Klaster_Produk_Periodik_Historis.ipynb` dari awal hingga akhir.
4. Periksa output pada `data/features/clustering/historical/`, khususnya `periode.json` dan `produk_fitur_klaster.csv`.
5. Jalankan `Modeling_Klaster_Produk_Periodik_PostgreSQL.ipynb` dari awal hingga akhir.
6. Periksa hasil pada `data/outputs/clustering/historical/`.
7. Jika diperlukan, jalankan `FE_Klaster_Produk_Periodik_Dummy.ipynb` secara terpisah untuk menghasilkan skenario dummy. Jangan menimpa atau mencampur output historis dan dummy.

Notebook menggunakan pencarian root proyek berdasarkan keberadaan `config/database.py`. Karena itu, jalankan notebook dari folder di dalam proyek atau pastikan root proyek berada pada jalur direktori kerja notebook.

## 10. Keterbatasan dan kehati-hatian interpretasi

- Clustering bersifat unsupervised dan tidak memiliki label kebenaran (ground truth) untuk menghitung akurasi klasifikasi.
- Silhouette pada output K-Means masih relatif rendah, sehingga pemisahan cluster belum kuat.
- Stabilitas beberapa cluster/produk lebih rendah daripada yang lain.
- Perubahan periode analisis dapat mengubah komposisi produk dan hasil clustering.
- Periode awal operasional Medokan dapat memengaruhi fitur tren dan konsistensi bulanan.
- Fitur harga menggunakan `harga_toko`; harga kanal online dan markup tidak dimasukkan sebagai fitur pada pipeline FE ini.
- Jam transaksi tidak digunakan sebagai fitur.
- Produk yang tidak memenuhi ambang minimum tidak masuk proses clustering, tetapi tetap dicatat pada tabel fitur lengkap dan daftar pengecualian.
- Clustering tidak mengukur HPP, margin, profitabilitas, waste, atau kapasitas operasional.
- Data dummy bersifat sintetis dan tidak boleh dilaporkan sebagai transaksi aktual.

## 11. Hubungan dengan clustering pada dashboard

`dashboard/clustering_service.py` menyediakan implementasi clustering tersendiri untuk bagian Pengelompokan Produk pada aplikasi Streamlit. Service tersebut membaca data staging berdasarkan filter dashboard dan membangun clustering K-Means secara dinamis.

Notebook pada folder `modelling/clustering/notebooks/` merupakan eksperimen analitis yang lebih lengkap, termasuk perbandingan empat algoritma dan evaluasi stabilitas. Model artifact `model_klaster.joblib` yang dihasilkan notebook tidak otomatis digunakan oleh service dashboard; keduanya merupakan jalur implementasi yang berbeda pada source code saat ini.

## 12. Struktur folder terkait

```text
data/
├── features/
│   └── clustering/
│       ├── historical/
│       │   ├── menu_harian.csv
│       │   ├── produk_fitur_full.csv
│       │   ├── produk_fitur_klaster.csv
│       │   ├── produk_dikecualikan.csv
│       │   ├── scaler_produk.joblib
│       │   └── periode.json
│       └── dummy/
│           └── (output FE skenario dummy)
└── outputs/
    └── clustering/
        ├── comparison/
        │   └── uji_dummy.csv
        └── historical/
            ├── produk_klaster.csv
            ├── produk_klaster_semua_model.csv
            ├── perbandingan_empat_model.csv
            ├── profil_semua_model.csv
            ├── ari_antar_model.csv
            ├── ringkasan_cluster.csv
            ├── kandidat_aksi.csv
            ├── metrik_k.csv
            ├── model_klaster.joblib
            ├── pemilihan_k.png
            ├── dendrogram.png
            ├── profil_cluster.png
            └── pca_klaster.png

modelling/
└── clustering/
    ├── docs/
    │   └── README_Clustering_Pizza_Fuzta.md
    └── notebooks/
        ├── FE_Klaster_Produk_Periodik_Historis.ipynb
        ├── FE_Klaster_Produk_Periodik_Dummy.ipynb
        └── Modeling_Klaster_Produk_Periodik_PostgreSQL.ipynb
```

---

**Proyek:** Pizza Fuzta – Data Science  
**Metode:** Feature Engineering dan Unsupervised Learning (Clustering)  
**Sumber data:** PostgreSQL schema `mart`  
**Periode historis pada output yang didokumentasikan:** 30 Juli 2025 – 9 Juli 2026
