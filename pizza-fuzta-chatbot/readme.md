#  **Pizza Fuzta Chatbot**
Chatbot berbasis **Retrieval-Augmented Generation (RAG)** yang dikembangkan untuk membantu sistem operasional dan memberikan informasi kepada owner, kasir, dan pelanggan Pizza Fuzta.
Chatbot ini mengintegrasikan Large Language Model (LLM), PostgreSQL, dan model deep learning yang telah dikembangkan untuk mendukung penyediaan informasi berdasarkan data bisnis Pizza Fuzta.

## **Project Overview**

Pizza Fuzta Chatbot dirancang untuk menyediakan layanan informasi melalui dua kanal utama:

- **Web Application** –> chatbot yang dapat diakses melalui aplikasi web.
- **Telegram Bot** –> chatbot yang dapat digunakan melalui Telegram.

Sistem menerapkan pembagian hak akses berdasarkan tiga jenis pengguna, yaitu Admin, Kasir, dan Customer. Setiap pengguna memiliki akses terhadap informasi dan fitur yang disesuaikan dengan perannya.

## Main Features
### 1. Role-Based Access
Chatbot memiliki tiga jenis pengguna:

| Role | Description |
|---|---|
| Admin | Mengakses informasi operasional, inventaris, dan analisis bisnis. |
| Kasir | Mengakses informasi operasional sesuai kewenangan kasir. |
| Customer | Mendapatkan informasi produk dan layanan Pizza Fuzta. |
Pada Telegram Bot, identifikasi role dilakukan menggunakan Telegram User ID.

### 2. Admin Features
Fitur yang disediakan untuk Admin meliputi:

- Memeriksa kondisi stok bahan baku.
- Melihat informasi keuangan dan omzet penjualan.
- Membandingkan performa penjualan antar-outlet.
- Melihat menu dengan penjualan tertinggi.
- Melihat menu yang jarang dibeli pelanggan.
- Mengakses hasil forecasting penjualan.

### 3. Cashier Features
- memperoleh informasi stok dan informasi operasional outlet.

### 4. Customer Features
Customer dapat menggunakan chatbot untuk memperoleh informasi mengenai:
- Daftar menu Pizza Fuzta.
- Menu terlaris.
- Informasi outlet.
- Alamat dan jam operasional.
- Panduan melakukan pemesanan.

### 5. RAG-Based Chatbot
Sistem menggunakan pendekatan **Retrieval-Augmented Generation (RAG)** untuk membantu menghasilkan jawaban berdasarkan informasi yang tersedia dalam sumber data.

Komponen utamanya meliputi:
- Retrieval informasi dari database PostgreSQL.
- Pemrosesan pertanyaan pengguna.
- Integrasi LLM untuk menghasilkan respons.
- Penyampaian jawaban sesuai konteks dan role pengguna.

### 6. Sales Forecasting Integration
Chatbot terintegrasi dengan model forecasting penjualan yang telah dikembangkan sebelumnya.
Model forecasting digunakan untuk memperoleh prediksi penjualan berdasarkan data masing-masing outlet, yaitu:
- Pizza Fuzta Karah.
- Pizza Fuzta Medokan.
Chatbot menggunakan hasil model yang tersedia dan tidak melakukan pelatihan ulang model forecasting setiap kali pengguna mengajukan pertanyaan.

## Tech Stack
| Technology | Usage |
|---|---|
| Python | Main programming language |
| FastAPI | Backend REST API |
| PostgreSQL | Relational database |
| Google Gemini API | LLM integration |
| Groq | LLM integration |
| TensorFlow | Machine learning model integration |
| Scikit-learn | Machine learning utilities |

## Project Structure
Struktur direktori utama project:
```text
pizza-fuzta-chatbot/
│
├── app/
│   ├── api.py
│   └── telegram.py
│
├── src/
│   └── chatbot.py
│
├── models/
│   └── [Model files]
│
├── .env
├── .env.example
├── .gitignore
├── requirements.txt
└── README.md
```

**Keterangan:**

- `app/api.py` – Menyediakan REST API menggunakan FastAPI.
- `app/telegram.py` – Mengelola interaksi pengguna melalui Telegram Bot.
- `src/chatbot.py` – Mengelola proses chatbot, termasuk pemrosesan pertanyaan dan integrasi RAG.
- `models/` – Menyimpan file model machine learning dan forecasting yang digunakan oleh sistem.
- `.env` – Menyimpan konfigurasi database, API key, dan token bot.
- `requirements.txt` – Menyimpan daftar dependency Python.

## ⚙️ Installation
### 1. Clone Repository
```bash
git clone <YOUR_REPOSITORY_URL>
```
Masuk ke direktori project:
```bash
cd pizza-fuzta-chatbot
```
### 2. Create Virtual Environment
```bash
python -m venv .venv
```
Aktifkan virtual environment.

**Windows:**
```bash
.venv\Scripts\activate
```
**Linux/macOS:**
```bash
source .venv/bin/activate
```

### 3. Install Dependencies
```bash
pip install -r requirements.txt
```
### 4. Environment Configuration
Buat file `.env` pada root direktori project.
Contoh konfigurasi:

### 5. Database Configuration
Pastikan PostgreSQL sudah berjalan dan database yang digunakan oleh chatbot telah tersedia.
Sesuaikan konfigurasi koneksi database pada file `.env`.

## Running the Application
Aplikasi dijalankan menggunakan dua proses utama, yaitu FastAPI dan Telegram Bot.
### 1. Run FastAPI
Buka terminal pertama dan jalankan:
```bash
uvicorn app.api:app --host 127.0.0.1 --port 8000 --reload
```
API akan berjalan pada:
```text
http://127.0.0.1:8000
```
Dokumentasi API dapat diakses melalui:
```text
http://127.0.0.1:8000/docs
```
### 2. Run Telegram Bot
Buka terminal kedua, aktifkan virtual environment, kemudian jalankan:
```bash
python app/telegram.py
```
Jika konfigurasi berhasil, Telegram Bot akan mulai berjalan dan menerima pesan dari pengguna.

### 3. Access Telegram Bot
Buka Telegram dan cari bot Pizza Fuzta 

Gunakan perintah berikut:
| Command | Description |
|---|---|
| `/start` | Memulai percakapan dengan bot. |
| `/help` | Menampilkan panduan penggunaan bot. |
| `/myid` | Melihat Telegram User ID dan role pengguna. |
| `/reset` | Menghapus riwayat percakapan pengguna. |

## API Endpoints
FastAPI menyediakan beberapa endpoint untuk menghubungkan chatbot dengan aplikasi lain.

| Method | Endpoint | Description |
|---|---|---|
| GET | `/health` | Memeriksa status API. |
| POST | `/chat` | Mengirim pertanyaan melalui aplikasi web. |
| GET | `/telegram/profile/{telegram_user_id}` | Mendapatkan informasi profil dan role Telegram. |
| POST | `/telegram/chat` | Mengirim pertanyaan dari Telegram ke chatbot. |
| DELETE | `/telegram/history/{telegram_user_id}` | Menghapus riwayat percakapan pengguna. |

Endpoint yang memerlukan autentikasi menggunakan header:
```http
X-API-Key: [YOUR_CHATBOT_API_KEY]
```
## User Role Configuration

Pembagian role Telegram dilakukan melalui konfigurasi Telegram User ID pada `.env`.
Contoh:

```env
ADMIN_TELEGRAM_IDS=123456789
CASHIER_TELEGRAM_IDS=987654321
```

Ketentuan role:

- Telegram User ID yang terdaftar pada `ADMIN_TELEGRAM_IDS` akan mendapatkan role Admin.
- Telegram User ID yang terdaftar pada `CASHIER_TELEGRAM_IDS` akan mendapatkan role Kasir.
- Pengguna yang tidak terdaftar akan mendapatkan role Customer.

Setelah mengubah konfigurasi role, restart FastAPI agar perubahan diterapkan.

## System Architecture
Alur umum sistem:
```text
                 USER
                   |
          +--------+--------+
          |                 |
      Web App          Telegram Bot
          |                 |
          |             FastAPI
          |                 |
          +--------+--------+
                   |
              Chatbot Core
                   |
             RAG Processing
                   |
          +--------+---------+
          |                  |
      PostgreSQL         LLM API
          |                  |
          +--------+---------+
                   |
              Chat Response
                   |
             User Interface
```
Model forecasting yang telah tersedia juga dapat digunakan sebagai sumber informasi tambahan untuk menjawab pertanyaan terkait prediksi penjualan.

## Important Notes

1. Pastikan PostgreSQL aktif sebelum menjalankan chatbot.
2. Pastikan seluruh environment variables telah dikonfigurasi dengan benar.
3. Jalankan FastAPI sebelum menjalankan Telegram Bot.
4. Pastikan API key dan token Telegram masih valid.
5. Jangan membagikan kredensial API maupun database.
6. Pastikan akses fitur benar-benar dibatasi berdasarkan role, baik pada chatbot maupun fungsi yang dipanggil.
7. Model forecasting harus tersedia pada lokasi yang sesuai dengan konfigurasi source code.

## 👨‍💻 Development

Project ini dikembangkan sebagai bagian dari pengembangan sistem chatbot dan analitik untuk UMKM Pizza Fuzta.
Fokus pengembangan meliputi integrasi RAG, pengelolaan informasi bisnis, pembagian hak akses pengguna, serta integrasi model machine learning untuk mendukung pengambilan keputusan.

---
