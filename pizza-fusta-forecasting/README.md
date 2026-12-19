# 📈 Pizza Fuzta Sales Forecasting

### Sistem Peramalan Omzet Penjualan Harian Pizza Fuzta Menggunakan BiLSTM dan Random Forest Regressor

## 1. about project

### 1.1 Project Overview

Pizza Fuzta Sales Forecasting merupakan project AI Engineer yang dikembangkan untuk melakukan peramalan omzet penjualan harian pada dua outlet Pizza Fuzta, yaitu Karah dan Medokan.

Project ini menggunakan pendekatan Time Series Forecasting berbasis Machine Learning, statistik, dan Deep Learning dengan beberapa metode untuk mempelajari pola historis penjualan dan menghasilkan prediksi total penjualan pada periode mendatang.

Selain pengembangan model forecasting, project ini juga menerapkan algoritma Random Forest Regressor untuk menangani missing value pada data omzet harian. Proses ini bertujuan menyediakan data historis yang lebih lengkap sebelum digunakan dalam analisis dan pemodelan.

Pengembangan dilakukan secara terpisah untuk masing-masing outlet karena setiap outlet memiliki karakteristik dan pola penjualan yang berbeda.

### 1.2 Business problem

Pizza Fuzta membutuhkan kemampuan untuk memperkirakan pendapatan pada periode mendatang sebagai dasar dalam menyusun perencanaan dan strategi bisnis. Selama ini, data penjualan historis belum sepenuhnya dimanfaatkan untuk menghasilkan estimasi hasil penjualan yang dapat membantu hasil penjualan mengantisipasi perkembangan penjualan. Tanpa adanya prediksi yang memadai, owner akan kesulitan memperkirakan potensi pendapatan, menentukan target penjualan, serta merencanakan kebutuhan operasional berdasarkan kondisi bisnis yang mungkin terjadi di masa mendatang.

Permasalahan ini juga perlu diperhatikan karena Pizza Fuzta memiliki dua outlet, yaitu Karah dan Medokan, yang memiliki pola penjualan berbeda. Oleh karena itu, diperlukan forecasting omzet secara terpisah untuk masing-masing outlet dengan memanfaatkan data penjualan historis. Hasil peramalan diharapkan dapat memberikan gambaran mengenai estimasi pendapatan setiap outlet pada periode mendatang, sehingga owner dapat melakukan perencanaan dan mengambil keputusan bisnis secara lebih terarah berdasarkan tren penjualan sebelumnya.

## 2. Project Objectives

Tujuan pengembangan project ini adalah:

- Menganalisis pola historis omzet penjualan harian.
- Mengidentifikasi dan menangani data omzet yang kosong atau bernilai nol agar model forecasting bisa berjalan dengan baik.
- Mengembangkan model untuk melakukan forecasting total penjualan harian.
- Membandingkan performa beberapa metode forecasting.
- Menentukan model terbaik untuk masing-masing outlet.
- Menyediakan hasil prediksi yang dapat dimanfaatkan untuk mendukung pengambilan keputusan bisnis.

## 3. Dataset Description

Dataset yang digunakan merupakan data transaksi penjualan Pizza Fuzta.

Data transaksi diolah menjadi data omzet harian berdasarkan masing-masing outlet.

### 3.1 Outlet

Pada percobaan ini dataset dibagi menjadi 2 berdasarkan outlet, yaitu Pizza Fuzta Karah untuk outlet Karah dan Pizza Fuzta Medokan untuk outlet Medokan.

### 3.2 Fitur dan Variabel

Variabel target yang digunakan dalam forecasting ini adalah kolom Total Penjualan (Rp) pada dataset transaksi dari Pizza Fuzta. Selain itu digunakan juga fitur Waktu Order untuk mengagregasi data menjadi penjualan harian dari yang awalnya per transaksi. Lalu juga Outlet untuk memisahkan antara outlet Karah dan Medokan.

## 4. Methodology

Pada percobaan ini digunakan 3 model yaitu SARIMA, LSTM dan BiLSTM.

### 4.1 Preprocessing

#### 4.1.1 SARIMA

- Penanganan nilai kosong dengan Random Forest Imputer (setelah dibandingkan dengan imputer-imputer lain, Random Forest terbukti unggul).
- Mengonversi fitur Waktu Order menjadi format datetime.
- Mengolah data berdasarkan tanggal transaksi.
- Mengagregasi transaksi menjadi omzet harian.
- Memisahkan data berdasarkan outlet.
- Melakukan split data untuk train dan testing dengan perbandingan 80:20.
- Melakukan uji differencing dan melakukan difference satu kali untuk mencapai stasioner data.
- Melakukan Auto SARIMA untuk menentukan kandidat order.
- Melakukan analisis manual dari plot ACF PACF untuk menentukan order SARIMA yang lain.

#### 4.1.2 LSTM dan BiLSTM

- Penanganan nilai kosong dengan Random Forest Imputer (setelah dibandingkan dengan imputer-imputer lain, Random Forest terbukti unggul).
- Mengonversi fitur Waktu Order menjadi format datetime.
- Mengolah data berdasarkan tanggal transaksi.
- Mengagregasi transaksi menjadi omzet harian.
- Memisahkan data berdasarkan outlet.
- Melakukan split data untuk train, validation dan testing dengan perbandingan 70:15:15.
- Standarisasi dengan MinMaxScaler.
- Mengatur konfigurasi model.

### 4.2 Modeling

#### 4.2.1 SARIMA

- ACF PACF

![ACF PACF](images/sarima_acf_pacf.png)

- Model terbaik

![Model terbaik SARIMA](images/sarima_model_terbaik.png)

#### 4.2.2 LSTM dan BiLSTM

- Model dilatih pada beberapa window yaitu 7, 14, 28.
- Hasil epoch LSTM

![Hasil epoch LSTM](images/lstm_hasil_epoch.png)

- Model terbaik LSTM

![Model terbaik LSTM](images/lstm_model_terbaik.png)

- Hasil epoch BiLSTM

![Hasil epoch BiLSTM](images/bilstm_hasil_epoch.png)

- Model terbaik BiLSTM

![Model terbaik BiLSTM](images/bilstm_model_terbaik.png)

### 4.3 Kesimpulan Model

![Kesimpulan Model](images/kesimpulan_model.png)

Model yang digunakan untuk Pizza Fuzta Sales Forecasting adalah BiLSTM untuk Karah maupun Medokan dengan pemanggilan 7 hari sebelum hari yang dianalisis untuk outlet Medokan dan 28 hari untuk Karah. Model kemudian disimpan dalam file .keras beserta scaler dan metadatanya, begitu pun juga dengan Random Forest Imputer.

## 5. Project Forecasting

### 5.1 Gambaran Umum Project

Pizza Fuzta memiliki dua outlet dengan karakteristik penjualan yang berbeda. Oleh karena itu, proses forecasting dilakukan secara terpisah untuk setiap outlet agar model dapat mempelajari pola penjualan masing-masing.

Outlet yang digunakan dalam project ini:

- Pizza Fuzta Karah
- Pizza Fuzta Medokan

Target utama forecasting adalah omzet penjualan harian yang direpresentasikan oleh kolom `total_sales`.

### 5.2 Teknologi yang Digunakan

| Teknologi          | Kegunaan                          |
| ------------------ | --------------------------------- |
| Python             | Bahasa pemrograman utama          |
| TensorFlow / Keras | Pengembangan model BiLSTM         |
| Scikit-learn       | Preprocessing dan Random Forest   |
| Pandas             | Pengolahan data                   |
| NumPy              | Komputasi numerik                 |
| Matplotlib         | Visualisasi data                  |
| Joblib             | Penyimpanan dan pemuatan model    |
| Jupyter Notebook   | Eksperimen dan pengembangan model |

### 5.3 Project Structure

```text
pizza-fusta-forecasting/
│
├── .venv/
│
├── models/
│   ├── bilstm_pizza_fuzta_karah.keras
│   ├── bilstm_pizza_fuzta_medokan.keras
│   ├── metadata.json
│   ├── random_forest_karah.pkl
│   ├── random_forest_medokan.pkl
│   ├── random_forest_metadata.json
│   ├── scaler_pizza_fuzta_karah.pkl
│   └── scaler_pizza_fuzta_medokan.pkl
│
├── outputs/
│   ├── figure/
│   ├── figures/
│   └── predictions/
│
├── src/
│   ├── __init__.py
│   ├── data_loader.py
│   ├── database.py
│   ├── forecasting.py
│   ├── imputation.py
│   ├── preprocessing.py
│   └── visualization.py
│
├── .env
├── .gitignore
├── forecasting.ipynb
├── main.ipynb
├── main.py
├── random_forest.ipynb
├── requirement.txt
├── requirements-lock.txt
└── requirements.txt
```

### Penjelasan Direktori / File

| Direktori / File       | Fungsi                                                             |
| ---------------------- | ------------------------------------------------------------------ |
| `models/`              | Menyimpan model forecasting, model imputasi, scaler, dan metadata. |
| `outputs/figure/`      | Menyimpan hasil visualisasi.                                       |
| `outputs/figures/`     | Menyimpan kumpulan visualisasi eksperimen.                         |
| `outputs/predictions/` | Menyimpan hasil prediksi.                                          |
| `src/data_loader.py`   | Mengelola pengambilan data.                                        |
| `src/database.py`      | Mengelola koneksi database.                                        |
| `src/forecasting.py`   | Mengelola proses forecasting.                                      |
| `src/imputation.py`    | Mengelola proses imputasi data.                                    |
| `src/preprocessing.py` | Mengelola preprocessing data.                                      |
| `src/visualization.py` | Mengelola visualisasi hasil.                                       |
| `main.py`              | Titik masuk eksekusi program.                                      |
| `forecasting.ipynb`    | Notebook untuk menghasilkan model forecasting.                     |
| `random_forest.ipynb`  | Notebook untuk menghasilkan model Random Forest untuk imputasi.    |
| `main.ipynb`           | Notebook testing.                                                  |

## 6. Installation & Setup

### 6.1 Clone Repository

```bash
git clone [URL_REPOSITORY]
cd pizza-fusta-forecasting
```

### 6.2 Create Virtual Environment

```bash
python -m venv .venv
```

Aktifkan environment pada Windows:

```bash
.venv\Scripts\activate
```

### 6.3 Install Dependencies

```bash
pip install -r requirements.txt
```

### 6.4 Environment Configuration

Buat file `.env` berdasarkan konfigurasi database yang digunakan.

Contoh:

```env
DB_HOST=
DB_PORT=
DB_NAME=
DB_USER=
DB_PASSWORD=
```

## 7. How to Run

Untuk menjalankan program utama:

```bash
python main.py
```
