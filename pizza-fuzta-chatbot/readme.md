# 🍕 Pizza Fuzta Chatbot

### AI-Powered Business Assistant for UMKM Pizza Fuzta

## 1. About ProjectProject Overview

Pizza Fuzta Chatbot merupakan sistem chatbot berbasis Artificial Intelligence (AI) yang dikembangkan untuk membantu operasional bisnis dan menyediakan informasi bagi pemilik usaha, kasir, serta pelanggan Pizza Fuzta.

Sistem ini mengintegrasikan pendekatan Retrieval-Augmented Generation (RAG) dengan Large Language Model (LLM) untuk menghasilkan jawaban berdasarkan informasi dan data bisnis yang tersedia.

Selain menyediakan layanan tanya jawab, chatbot juga terintegrasi dengan berbagai modul analisis dan machine learning untuk mendukung kebutuhan operasional dan pengambilan keputusan bisnis.

Chatbot dapat diakses melalui dua platform, yaitu aplikasi web dan Telegram.

## 2. Project Objectives

Tujuan pengembangan Pizza Fuzta Chatbot adalah:

- Menyediakan akses informasi bisnis melalui interaksi berbasis bahasa alami.
- Membantu pemilik usaha memantau kondisi operasional dan performa penjualan.
- Mempermudah pengelolaan informasi inventaris.
- Menyediakan informasi produk dan layanan kepada pelanggan.
- Mengintegrasikan model machine learning untuk mendukung analisis dan forecasting.
- Menerapkan pembatasan akses berdasarkan peran pengguna.

## 3. Business Problem

### Permasalahan yang Ingin Diselesaikan

Dalam menjalankan operasional bisnis, Pizza Fuzta yang memiliki dua outlet, yaitu Karah dan Medokan, menghasilkan berbagai data, mulai dari transaksi penjualan, omzet, persediaan stok, hingga informasi produk dan layanan. Data tersebut memiliki peran penting dalam mendukung aktivitas bisnis sehari-hari. Namun, banyaknya informasi yang perlu dipantau menjadi tantangan tersendiri bagi owner, terutama dalam memperoleh gambaran kondisi bisnis dari kedua outlet secara cepat dan menyeluruh. Proses pemeriksaan data yang masih dilakukan secara manual membuat owner perlu meluangkan waktu untuk mencari dan mengolah informasi sebelum dapat mengetahui perkembangan penjualan, memantau kondisi inventaris, maupun mengevaluasi performa masing-masing outlet.

Selain kebutuhan pemantauan operasional, owner juga membutuhkan informasi analitis yang dapat digunakan sebagai dasar dalam menentukan strategi dan mengambil keputusan bisnis. Informasi mengenai produk terlaris dan produk yang jarang dibeli pelanggan dapat membantu owner memahami pola pembelian serta mengevaluasi performa setiap produk. Data transaksi juga memiliki potensi untuk dimanfaatkan dalam menghasilkan prediksi pendapatan pada periode mendatang, sehingga owner dapat memperoleh gambaran mengenai potensi penjualan sebagai bahan pertimbangan dalam menyusun perencanaan bisnis. Di sisi lain, pemantauan stok bahan baku perlu dilakukan secara terpisah berdasarkan masing-masing outlet agar ketersediaan inventaris dapat dikelola sesuai dengan kebutuhan operasional setiap cabang.

Tidak hanya berfokus pada kebutuhan internal bisnis, Pizza Fuzta juga perlu menyediakan akses informasi yang mudah bagi pelanggan. Informasi mengenai produk, menu, dan layanan perlu tersedia secara cepat agar pelanggan dapat memperoleh informasi yang dibutuhkan tanpa harus selalu bertanya secara langsung kepada pihak usaha. Selain itu, feedback pelanggan merupakan aspek penting yang perlu diperhatikan untuk memahami pengalaman dan tingkat kepuasan pelanggan. Melalui pemantauan dan analisis feedback, owner dapat mengidentifikasi tanggapan pelanggan serta mengetahui aspek produk maupun layanan yang perlu dipertahankan atau ditingkatkan.

Berdasarkan berbagai kebutuhan tersebut, Pizza Fuzta memerlukan suatu sistem yang mampu mengintegrasikan data bisnis dan menyajikan informasi secara cepat, terstruktur, serta mudah diakses. Untuk menjawab kebutuhan tersebut, dikembangkan chatbot AI yang mengintegrasikan data bisnis dari database, Large Language Model (LLM), dan model machine learning dalam satu sistem. Chatbot ini memungkinkan owner memperoleh informasi operasional dan analitis melalui pertanyaan menggunakan bahasa sehari-hari, sementara pelanggan dapat mengakses informasi terkait produk dan layanan dengan lebih mudah. Integrasi model machine learning(khususnya deep learning) juga memungkinkan sistem menyediakan kemampuan prediksi pendapatan serta analisis data lainnya sesuai dengan fungsi yang dikembangkan. Dengan demikian, sistem ini diharapkan dapat mengurangi ketergantungan pada pemeriksaan data secara manual, mempermudah akses informasi, serta mendukung proses evaluasi dan pengambilan keputusan bisnis Pizza Fuzta berdasarkan data.

## 4. Proposed Solution

Pizza Fuzta Chatbot dikembangkan sebagai asisten bisnis berbasis AI yang menyediakan informasi sesuai dengan kebutuhan dan hak akses pengguna.

Sistem memiliki tiga jenis pengguna:

- **Admin:** memperoleh informasi bisnis, keuangan, inventaris, dan analisis penjualan.
- **Kasir:** memperoleh informasi operasional sesuai kewenangannya.
- **Customer:** memperoleh informasi menu, produk, outlet, dan layanan Pizza Fuzta.

Sistem menggunakan RAG untuk menghubungkan pertanyaan pengguna dengan informasi yang tersedia dalam database dan sumber data lainnya.

## 5. User Roles & Features

### 5.1 Admin

Fitur yang ditujukan untuk pemilik usaha:

- Memeriksa kondisi stok bahan baku.
- Melihat informasi omzet penjualan.
- Membandingkan performa penjualan antar-outlet.
- Melihat menu dengan penjualan tertinggi.
- Melihat menu yang jarang dibeli pelanggan.
- Mengakses hasil forecasting omzet penjualan.
- Mengakses hasil analisis bisnis yang tersedia.

### 5.2 Kasir

Fitur yang ditujukan untuk kebutuhan operasional kasir:

- Memperoleh informasi stok sesuai kewenangan.
- Memperoleh informasi operasional outlet.
- Mengakses fitur chatbot sesuai hak akses yang diberikan.

### 5.3 Customer

Fitur yang ditujukan untuk pelanggan:

- Melihat informasi menu Pizza Fuzta.
- Mengetahui menu terlaris.
- Memperoleh informasi outlet.
- Mengetahui alamat dan jam operasional.
- Memperoleh panduan pemesanan.

## 6. System Architecture

Sistem dikembangkan menggunakan arsitektur modular yang memisahkan antarmuka pengguna, backend API, chatbot core, database, dan modul analisis.

Komponen utama:

| Komponen                | Fungsi                                             |
| ----------------------- | -------------------------------------------------- |
| Web Application         | Antarmuka chatbot berbasis web                     |
| Telegram Bot            | Antarmuka chatbot melalui Telegram                 |
| FastAPI                 | Menyediakan layanan REST API                       |
| Chatbot Core            | Mengelola proses percakapan                        |
| RAG                     | Mengambil informasi berdasarkan konteks pertanyaan |
| PostgreSQL              | Menyimpan data bisnis                              |
| LLM                     | Menghasilkan respons berbasis bahasa alami         |
| Machine Learning Models | Mendukung forecasting dan analisis bisnis          |

## 7. Retrieval-Augmented Generation (RAG)

Sistem menerapkan pendekatan Retrieval-Augmented Generation untuk membantu chatbot menghasilkan jawaban berdasarkan informasi yang tersedia. Pengambilan data dilakukan dari database PostgreSQL.

### 7.1 RAG Overview

RAG menggabungkan proses pengambilan informasi (retrieval) dengan kemampuan generasi bahasa dari Large Language Model.

### 7.2 Data Source

Sumber informasi utama sistem berasal dari database PostgreSQL.

Data yang dimanfaatkan mencakup:

- Data transaksi penjualan.
- Data manajemen stok.
- Data pelanggan dan komentar.
- Data hasil analisis sentimen.
- Data informasi bisnis (seperti jam operasional, link Google Maps, dan sebagainya).

### 7.3 Retrieval Process

Secara umum, alur retrieval meliputi:

1. Pengguna mengirimkan pertanyaan.
2. Sistem memproses dan mengidentifikasi maksud pertanyaan.
3. Sistem menentukan fungsi dan sumber data yang relevan.
4. Sistem mengambil data dari database.
5. Query dijalankan untuk mengambil informasi dari PostgreSQL.
6. Hasil pengambilan data diteruskan ke proses generasi jawaban.
7. Chatbot menyampaikan respons kepada pengguna.

### 7.4 Response Generation

Informasi yang diperoleh dari proses retrieval digunakan sebagai konteks untuk membantu LLM menghasilkan jawaban sesuai pertanyaan pengguna.

### 7.5 Fallback Mechanism

Jika chatbot tidak dapat menjawab pertanyaan atau informasi yang dibutuhkan tidak tersedia, sistem menyediakan respons fallback beserta contoh pertanyaan yang didukung oleh fitur chatbot.

1. Jika pertanyaan di luar scope sistem, chatbot akan memberikan saran pertanyaan yang relevan sesuai role pengguna.
2. Pertanyaan dan batas penggunaan pertanyaan setiap role memiliki batas masing-masing.
3. Sistem memiliki 3 LLM yaitu Gemini sebagai provider utama, lalu Groq dan OpenRouter. LLM tersebut memahami pertanyaan pengguna. Jika provider mengalami limit atau error, sistem akan berpindah ke provider selanjutnya. Jika ketiga provider mengalami gangguan atau token habis, sistem akan memberikan peringatan: "Maaf sistem sedang dalam gangguan, coba lagi nanti".

## 8. Large Language Model (LLM)

Sistem mengintegrasikan layanan LLM untuk memproses pertanyaan dan menghasilkan respons dalam bahasa alami.

| Teknologi         | Fungsi             |
| ----------------- | ------------------ |
| Google Gemini API | Model LLM utama    |
| Groq API          | Model LLM backup 1 |
| OpenRouter API    | Model LLM backup 2 |

Model dan provider yang digunakan mengikuti konfigurasi yang tersedia pada environment project.

## 9. Scope Sistem

Pizza Fuzta Chatbot tidak hanya digunakan untuk memperoleh informasi melalui database, tetapi juga dirancang untuk memanfaatkan hasil pengembangan model machine learning.

### 9.1 Manajemen Stok

Menyediakan informasi dan pengelolaan inventaris bahan baku pada masing-masing outlet Pizza Fuzta.

Ruang lingkup fitur:

- Memeriksa kondisi dan ketersediaan stok bahan baku.
- Memantau stok berdasarkan masing-masing outlet.

Contoh pertanyaan:

1. "Berapa pendapatan Pizza Fuzta hari ini?"
2. "Berapa omzet Pizza Fuzta bulan ini?"
3. "Outlet mana yang memiliki penjualan tertinggi?"
4. "Bahan baku apa yang stoknya paling sedikit?"
5. "Bahan baku apa yang sudah habis?"
6. "Bagaimana kondisi stok bahan baku outlet Karah?"

### 9.2 Forecasting

Sistem juga terintegrasi dengan model forecasting yang sebelumnya telah dibuat (dapat dilihat pada bagian forecasting).

Contoh pertanyaan:

1. "Bandingkan prediksi omzet kedua outlet untuk 7 hari ke depan."
2. "Berapa prediksi omzet kedua outlet untuk 7 hari ke depan?"

### 9.3 Analisis Sentimen

Sistem juga terintegrasi dengan sistem analisis sentimen yang sebelumnya telah dibuat (dapat dilihat pada bagian analisis sentimen).

Contoh pertanyaan:

1. "Bagaimana analisis sentimen pelanggan Pizza Fuzta?"
2. "Bagaimana perbandingan sentimen pelanggan kedua outlet?"
3. "Tampilkan 10 komentar negatif pelanggan Pizza Fuzta."

### 9.4 Seputar Transaksi dan Outlet

Sistem juga dapat menjawab pertanyaan seputar transaksi penjualan seperti produk terlaris, informasi outlet, lokasi outlet, dan sebagainya.

Contoh pertanyaan:

1. "Apa menu paling laris bulan ini?"
2. "Tunjukkan dashboard penjualan."
3. "Apakah Pizza Fuzta sekarang buka?"
4. "Di mana lokasi outlet Pizza Fuzta?"

## 10. Tech Stack

| Teknologi           | Kegunaan                          |
| ------------------- | --------------------------------- |
| Python              | Bahasa pemrograman utama          |
| FastAPI             | Backend REST API                  |
| PostgreSQL          | Database                          |
| SQLAlchemy          | Interaksi dengan database         |
| Google Gemini API   | Integrasi LLM                     |
| Groq API            | Integrasi LLM                     |
| OpenRouter API      | Integrasi LLM                     |
| TensorFlow          | Integrasi model deep learning     |
| Scikit-learn        | Machine learning                  |
| Pandas              | Pengolahan data                   |
| NumPy               | Komputasi numerik                 |
| Joblib              | Penyimpanan dan pemuatan model    |
| HTTPX               | Komunikasi HTTP                   |
| Python Telegram Bot | Integrasi Telegram                |
| Python-dotenv       | Pengelolaan environment variables |

## 11. Project Structure

```text
pizza-fuzta-chatbot/
│
├── app/
│   ├── __init__.py
│   ├── api.py
│   └── telegram.py
│
├── config/
│   └── links.json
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
├── src/
│   ├── chatbot.py
│   ├── config.py
│   ├── database.py
│   ├── forecasting.py
│   ├── inventory.py
│   ├── llm.py
│   ├── product_analysis.py
│   ├── rag.py
│   ├── sales.py
│   └── sentiment_analysis.py
│
├── .env
├── .gitignore
├── bilstm_imputer.ipynb
├── data_karah_medokan_gabungan_fix.csv
├── hasil_forecasting_bilstm.csv
├── main.ipynb
├── main.py
├── random_forest.ipynb
└── requirements.txt
```

### Penjelasan Modul

| File                        | Fungsi                                                                                                                                                             |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `app/api.py`                | API untuk Pizza Fuzta Chatbot menggunakan FastAPI. Tugas utamanya adalah menjadi penghubung antara sistem chatbot dengan dua platform, yaitu Laravel dan Telegram. |
| `app/telegram.py`           | Menghubungkan pengguna Telegram dengan chatbot Pizza Fuzta melalui FastAPI.                                                                                        |
| `src/chatbot.py`            | Mengatur bagaimana chatbot menerima pertanyaan pengguna, memahami maksud pertanyaan, memilih fungsi yang sesuai, mengambil data, kemudian menghasilkan jawaban.    |
| `src/config.py`             | Membaca file konfigurasi `links.json` dan menyimpan isinya ke variabel `LINKS` agar bisa digunakan oleh chatbot.                                                   |
| `src/database.py`           | Mengatur konfigurasi koneksi PostgreSQL, membuat database engine menggunakan SQLAlchemy, dan menguji koneksi database.                                             |
| `src/forecasting.py`        | Mengatur berjalannya model forecasting.                                                                                                                            |
| `src/inventory.py`          | Mengambil informasi mengenai kondisi stok.                                                                                                                         |
| `src/llm.py`                | Mengatur koneksi chatbot ke provider (Gemini, Groq, OpenRouter).                                                                                                   |
| `src/product_analysis.py`   | Melakukan analisis transaksi seperti produk terlaris dan sebagainya.                                                                                               |
| `src/rag.py`                | Menghubungkan pertanyaan chatbot Pizza Fuzta dengan data dari PostgreSQL.                                                                                          |
| `src/sales.py`              | Mengambil dan mengolah data penjualan Pizza Fuzta dari PostgreSQL.                                                                                                 |
| `src/sentiment_analysis.py` | Mengatur berjalannya model sentimen.                                                                                                                               |
| `config/links.json`         | Berisi link dan informasi outlet Pizza Fuzta, seperti link ShopeeFood dan sebagainya.                                                                              |

## 12. Installation & Setup

### 12.1 Clone Repository

```bash
git clone [URL_REPOSITORY]
cd pizza-fuzta-chatbot
```

### 12.2 Create Virtual Environment

```bash
python -m venv .venv
```

Aktifkan virtual environment pada Windows:

```bash
.venv\Scripts\activate
```

### 12.3 Install Dependencies

```bash
pip install -r requirements.txt
```

### 12.4 Environment Configuration

Buat file `.env` pada direktori utama project.

Contoh konfigurasi:

```env
# =================================
# DATABASE CONFIGURATION
# =================================

DB_HOST=
DB_PORT=
DB_NAME=
DB_USER=
DB_PASSWORD=

# =================================
# LLM API CONFIGURATION
# =================================

GEMINI_API_KEY=
GROQ_API_KEY=
OPENROUTER_API_KEY=

# =================================
# LLM PROVIDER CONFIGURATION
# =================================

PRIMARY_LLM=gemini
ENABLE_GROQ=true
ENABLE_OPENROUTER=true

# OpenRouter hanya menggunakan model gratis
GEMINI_MODEL=gemini-3.8-flash
GROQ_MODEL=qwen/qwen3.8-27b
OPENROUTER_MODEL=nvidia/nemotron-3.5-lightning:free

# =================================
# CHATBOT API
# =================================

CHATBOT_API_KEY=
CHATBOT_OWNER_KEY=
CHATBOT_TELEGRAM_KEY=

# =================================
# TELEGRAM ROLE
# =================================

ADMIN_TELEGRAM_IDS=
CASHIER_TELEGRAM_IDS=

# =================================
# TELEGRAM BOT
# =================================

TELEGRAM_BOT_TOKEN=

# =================================
# API SERVER
# =================================

TELEGRAM_API_URL=http:
```

Sesuaikan nama variabel dengan implementasi aktual.

Jangan mengunggah file `.env`, API key, password database, atau token Telegram ke repository publik.

## 13. How to Run

Sistem dijalankan melalui dua proses utama.

### 13.1 Run FastAPI

```bash
uvicorn app.api:app --host 127.0.0.1 --port 8000 --reload
```

API berjalan pada:

```text
http://127.0.0.1:8000
```

Dokumentasi API:

```text
http://127.0.0.1:8000/docs
```

### 13.2 Run Telegram Bot

Buka terminal baru:

```bash
python app/telegram.py
```

Setelah berhasil dijalankan, bot dapat menerima pesan melalui Telegram.

### Integrasi dasbor Laravel

Lihat [panduan konfigurasi dan pengujian](../docs/api.md#asisten-ai-pada-dasbor-owner). Gunakan kunci berbeda minimal 32 karakter di header `X-API-Key`. Kunci customer hanya dapat memanggil `/chat` sebagai customer. Kunci owner dapat memanggil `/chat` sebagai admin dan `/forecast` untuk prediksi. Klien tidak dapat menentukan role di payload. Endpoint Telegram memakai kunci khusus bot. Kasir Telegram hanya dapat menggunakan fitur publik sampai cabangnya dapat diverifikasi. Untuk dasbor gunakan port 8002 agar tidak bentrok dengan Laravel.
