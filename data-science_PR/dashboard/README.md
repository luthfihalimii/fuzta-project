# Pizza Fuzta Dashboard

Dashboard interaktif berbasis **Streamlit** untuk membantu pemilik Pizza Fuzta memantau penjualan dan melihat pengelompokan produk berdasarkan pola penjualan. Aplikasi membaca data dari PostgreSQL pada schema `mart`.

**Deployment:** https://dashboarddatascience.streamlit.app/

> URL di atas merupakan alamat deployment yang digunakan proyek. Pastikan aplikasi dan koneksi database masih aktif ketika dashboard diperiksa.

## 1. Fitur utama

### 1.1 Ringkasan penjualan

Dashboard menyediakan ringkasan dan visualisasi penjualan berdasarkan data pada Data Mart, antara lain:

- Ringkasan transaksi dan pendapatan.
- Filter jenis order.
- Filter outlet.
- Filter rentang/periode tanggal.
- Tren pendapatan.
- Distribusi pendapatan berdasarkan kanal.
- Distribusi kategori dan ukuran produk.
- Top 5 produk.

Ketersediaan data pada visualisasi mengikuti data yang berhasil dibaca dari PostgreSQL dan filter yang dipilih pengguna.

### 1.2 Pengelompokan produk

Dashboard juga memiliki bagian **Pengelompokan Produk**. Proses ini dijalankan melalui `clustering_service.py` berdasarkan transaksi dan data referensi yang dibaca dari tabel staging PostgreSQL.

Secara garis besar, prosesnya meliputi:

1. Membaca transaksi, harga produk, dan referensi kombo dari tabel staging.
2. Mengikuti filter transaksi yang dipilih pada dashboard.
3. Menguraikan produk dalam transaksi dan komposisi paket kombo.
4. Membentuk fitur perilaku penjualan per produk.
5. Melakukan transformasi, seleksi fitur, dan standardisasi.
6. Menjalankan K-Means dan menghitung Silhouette Score jika jumlah data memenuhi syarat.
7. Menampilkan hasil pengelompokan dan visualisasi pendukung.

**Catatan:** clustering pada dashboard dihitung kembali berdasarkan data/filter aktif menggunakan implementasi di `clustering_service.py`. Ini berbeda dari eksperimen clustering lengkap pada notebook di `modelling/clustering/notebooks/`, yang membandingkan beberapa algoritma dan melakukan evaluasi lebih luas.

## 2. Struktur file dashboard

Folder `dashboard/` pada repository berisi:

| File/folder                      | Fungsi                                                                                                                |
| -------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| `app.py`                         | Aplikasi utama Streamlit: membaca Data Mart, menampilkan filter, KPI, grafik, tabel, dan bagian pengelompokan produk. |
| `clustering_service.py`          | Fungsi untuk membaca tabel staging dan membentuk fitur serta hasil clustering produk untuk dashboard.                 |
| `etl_fact_sales_from_staging.py` | Script ETL untuk membangun ulang tabel fakta pada Data Mart dari `mart.stg_transaksi_bersih`.                         |
| `load_dummy_to_staging.py`       | Script validasi dan pemuatan CSV transaksi dummy ke tabel staging PostgreSQL.                                         |
| `assets/logo.png`                | Aset logo yang digunakan aplikasi.                                                                                    |
| `requirements.txt`               | Daftar dependensi Python aplikasi.                                                                                    |
| `README.md`                      | Dokumentasi aplikasi dan cara konfigurasi.                                                                            |

Koneksi database berada di `config/database.py` pada **root proyek**, bukan di dalam folder `dashboard/`. Aplikasi mengimpor `engine` dari modul tersebut.

## 3. Arsitektur dan sumber data

Aplikasi menggunakan PostgreSQL sebagai sumber data.

### 3.1 Data Mart untuk ringkasan penjualan

`app.py` membaca tabel pada schema `mart`, terutama:

- `mart.fact_sales`
- `mart.fact_sales_item`
- `mart.fact_product_sales`
- `mart.dim_product`
- `mart.dim_outlet`
- `mart.dim_order`
- `mart.dim_payment`

### 3.2 Tabel staging untuk pengelompokan produk

`clustering_service.py` membaca:

- `mart.stg_transaksi_bersih`
- `mart.stg_harga_produk`
- `mart.stg_harga_combo`

Dengan demikian, ringkasan penjualan dan pengelompokan produk menggunakan kelompok tabel yang berbeda sesuai fungsi masing-masing.

## 4. Konfigurasi koneksi database

Aplikasi menggunakan `config/database.py` di root proyek. Untuk lingkungan lokal, konfigurasi dapat menggunakan file `.env`. Untuk Streamlit Community Cloud, simpan konfigurasi koneksi melalui **App settings → Secrets** sesuai nama variabel yang dibaca oleh `config/database.py`.

Contoh variabel koneksi yang digunakan pada dokumentasi konfigurasi:

```toml
DB_HOST = "alamat_host_postgresql"
DB_PORT = "5432"
DB_NAME = "nama_database"
DB_USER = "username_dashboard"
DB_PASSWORD = "password_database"
DB_SSLMODE = "require"
```

Sesuaikan nama dan format variabel dengan implementasi `config/database.py` serta pengaturan PostgreSQL yang digunakan. Jangan memasukkan kredensial asli ke repository, README, screenshot, atau Google Drive yang dapat diakses publik.

Untuk akun dashboard, gunakan prinsip hak akses minimum. Berikan hak baca (`SELECT`) pada schema dan tabel/view yang diperlukan. Jangan menggunakan akun dashboard dengan hak tulis atau hak administratif jika tidak diperlukan.

## 5. Menjalankan dashboard secara lokal

Jalankan perintah dari **root proyek** (folder yang memiliki `config/`, `dashboard/`, dan `data/`):

1. Buat dan aktifkan virtual environment.
2. Install dependensi:

    ```bash
    pip install -r dashboard/requirements.txt
    ```

3. Siapkan `.env` pada root proyek sesuai kebutuhan `config/database.py`.
4. Pastikan database PostgreSQL dapat diakses dan tabel yang dibutuhkan sudah tersedia.
5. Jalankan aplikasi:

    ```bash
    streamlit run dashboard/app.py
    ```

Jangan mengunggah `.env` yang berisi kredensial ke GitHub.

## 6. Script ETL dan pemuatan data dummy

Kedua script ini merupakan utilitas pendukung pipeline data. Keduanya bukan bagian dari proses render halaman dashboard setiap kali aplikasi dibuka.

### 6.1 `load_dummy_to_staging.py`

Script ini:

- Membaca CSV `dummy_transaksi_20261101_20261212.csv`.
- Memeriksa kesesuaian kolom dan jumlah baris yang diharapkan (981 baris pada konfigurasi script saat ini).
- Memeriksa nomor transaksi duplikat, nilai kosong, rentang tanggal, outlet, dan label `sumber_data`.
- Menyiapkan record dan memasukkannya ke PostgreSQL dalam transaksi database.

**Catatan sebelum menjalankan:** nama CSV pada script berupa path relatif, sehingga script mengharapkan file berada pada working directory saat perintah dijalankan. Pada arsip proyek, CSV berada di `data/raw/dummy/`. Sesuaikan working directory atau path CSV sebelum menjalankan script. Script juga memerlukan variabel koneksi database pada `.env`.

### 6.2 `etl_fact_sales_from_staging.py`

Script ini membangun ulang tabel fakta dari `mart.stg_transaksi_bersih`, termasuk:

- `mart.fact_sales`
- `mart.fact_sales_item`
- `mart.fact_product_sales`

Script menyediakan mode **dry-run** sebagai perilaku default. Perubahan database hanya dilakukan dengan opsi `--apply --confirm-rebuild`.

**Peringatan:** mode apply menghapus isi tabel fakta terkait sebelum membangunnya kembali. Jalankan hanya setelah backup database diverifikasi dan setelah mendapat persetujuan administrator database.

**Catatan path master data:** script saat ini mencari file harga dan kombo pada `data/reference/data_harga_produk.csv` dan `data/reference/data_combo_karah.csv`. Pada arsip proyek yang diperiksa, file referensi berada di `data/raw/reference/`. Samakan lokasi file atau perbarui path di script sebelum menjalankan ETL. Jangan menganggap script siap dijalankan tanpa penyesuaian tersebut.

## 7. Dependensi

Daftar dependensi aplikasi dikelola pada `requirements.txt`. Versi yang tercantum pada repository:

- Streamlit
- pandas
- NumPy
- Plotly
- SQLAlchemy
- psycopg2-binary
- python-dotenv
- openpyxl

Gunakan `requirements.txt` sebagai acuan instalasi environment aplikasi.

## 8. Keamanan dan operasional

- Simpan kredensial database hanya pada `.env` lokal atau Streamlit Secrets.
- Jangan commit `.env` ke repository.
- Batasi akses database berdasarkan kebutuhan aplikasi.
- Jangan membuka PostgreSQL ke seluruh internet. Gunakan aturan jaringan dan SSL yang sesuai dengan infrastruktur.
- Backup database sebelum menjalankan proses rebuild tabel fakta.
- Bedakan transaksi aktual dan transaksi dummy melalui kolom `sumber_data` saat melakukan analisis.

## 9. Batasan dokumentasi

Dokumentasi ini menjelaskan struktur dan perilaku yang terlihat pada source code dalam repository. Keberhasilan deployment, ketersediaan database, jadwal pembaruan otomatis, dan integrasi dengan aplikasi web lain perlu diverifikasi secara terpisah melalui pengujian aktual.
