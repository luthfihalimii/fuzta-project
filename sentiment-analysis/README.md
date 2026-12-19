# Pizza Fuzta: Sentiment Analysis

### Klasifikasi Sentimen Ulasan Pelanggan Menggunakan Ensemble Machine Learning dan Deep Learning Tanpa Transformer

Proyek **Sentiment Analysis Pizza Fuzta** dikembangkan oleh Tim Capstone Asah 2026 **A26-CS173** untuk mengelompokkan ulasan pelanggan ke dalam tiga kategori, yaitu **Negative, Neutral, dan Positive**. Model final menggunakan pendekatan _soft voting ensemble_ yang menggabungkan BiLSTM, Logistic Regression, dan Linear SVM.

Layanan inferensi disediakan melalui FastAPI agar model dapat digunakan oleh aplikasi utama Pizza Fuzta. Model dapat memproses satu ulasan maupun sekumpulan ulasan tanpa melakukan training ulang.

> **Catatan status:** README ini menjelaskan model dan paket layanan yang tersedia dalam repository. Endpoint pada `main.py` masih perlu disepakati sebagai kontrak integrasi final bersama tim AI Engineer (AE) dan Full Stack (FS) sebelum digunakan pada produksi.

---

## 1. Project Overview

Sentiment Analysis digunakan untuk memahami kecenderungan opini pelanggan dari teks ulasan. Pada Pizza Fuzta, hasil klasifikasi dapat membantu owner melihat gambaran tanggapan pelanggan terhadap pengalaman mereka, termasuk aspek produk, rasa, harga, dan pelayanan.

Sistem mengolah teks ulasan melalui preprocessing, kemudian memprediksi sentimen menggunakan model ensemble. Hasil prediksi terdiri atas label sentimen, skor confidence, dan probabilitas untuk setiap kelas.

Kelas sentimen yang digunakan:

| Kelas        | Definisi                                                                                                                              |
| ------------ | ------------------------------------------------------------------------------------------------------------------------------------- |
| **Positive** | Ulasan mengekspresikan penilaian atau pengalaman positif.                                                                             |
| **Neutral**  | Ulasan tidak menunjukkan penilaian yang jelas, berisi informasi atau pertanyaan, atau memuat penilaian positif dan negatif sekaligus. |
| **Negative** | Ulasan mengekspresikan penilaian atau pengalaman negatif.                                                                             |

Rating bintang pada file ulasan Pizza Fuzta tidak digunakan sebagai label sentimen. Label evaluasi eksternal dibaca dari kolom `sentiment_label`.

## 2. Project Objectives

Tujuan pengembangan proyek ini adalah:

- Mengembangkan model klasifikasi sentimen tiga kelas untuk teks ulasan pelanggan.
- Menyiapkan dataset yang relevan dengan domain makanan, restoran, dan hospitality.
- Melakukan preprocessing teks, pemeriksaan kualitas data, serta pencegahan data leakage.
- Membandingkan beberapa model Machine Learning dan Deep Learning tanpa menggunakan Transformer.
- Memilih konfigurasi model berdasarkan performa validation set dengan Macro-F1 sebagai metrik utama.
- Menguji model pada test set dan ulasan asli Pizza Fuzta sebagai evaluasi eksternal.
- Menyediakan layanan inferensi yang dapat digunakan melalui Python maupun REST API.

## 3. Dataset Description

### 3.1 Sumber Dataset

Dataset utama dibentuk dari empat sumber data publik yang disaring agar lebih relevan dengan domain makanan, restoran, dan hospitality.

| Dataset         | Sumber                                                                                                                                                                                  | Baris awal | Baris setelah validasi | Penggunaan                        |
| --------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------: | ---------------------: | --------------------------------- |
| **SmSA**        | [IndoNLU](https://github.com/IndoNLP/indonlu)                                                                                                                                           |     12.760 |                  6.170 | Training, validation, dan testing |
| **NusaX-Senti** | [NusaX](https://github.com/IndoNLP/nusax)                                                                                                                                               |      3.000 |                  1.290 | Training, validation, dan testing |
| **HoASA**       | [IndoNLU – HoASA ABSA-Airy](https://github.com/IndoNLP/indonlu)                                                                                                                         |      2.854 |                  2.832 | Training, validation, dan testing |
| **GMaps_FnB**   | [FoodSense](https://github.com/athiazhr/foodsense-app), [GeoSentimenPadang](https://github.com/RozhakDev/GeoSentimenPadang), dan [Zenodo 19238471](https://zenodo.org/records/19238471) |      6.987 |                  6.937 | Training saja (_train-only_)      |
| **Total**       |                                                                                                                                                                                         | **25.601** |             **17.229** |                                   |

Keterangan sumber:

- **SmSA** disaring ke ulasan kuliner yang relevan. Teks non-kuliner seperti politik dan berita serta data yang tidak sesuai dengan definisi kelas proyek dikeluarkan.
- **NusaX-Senti** menggunakan subset bahasa Indonesia, Jawa, dan Inggris. Data disaring ke domain kuliner/hospitality dan diperiksa berdasarkan kelompok ID agar terjemahan paralel tidak tersebar ke split berbeda.
- **HoASA** berisi ulasan hospitality dengan label aspek. Ulasan campuran diselaraskan menjadi Neutral berdasarkan aturan yang diterapkan pada proses persiapan data.
- **GMaps_FnB** berisi ulasan restoran Indonesia. Label pada sumber ini dibentuk melalui pemeriksaan konteks teks bersama rating dan aturan berbasis kata/klausa. Dataset ini hanya ditambahkan ke training, bukan validation atau testing.

File `dataset_komentar.csv` bersifat opsional dan **tidak digunakan** pada run final karena hasil audit menunjukkan adanya noise dan label yang kurang konsisten.

### 3.2 Data Ulasan Pizza Fuzta untuk Evaluasi Eksternal

Selain dataset utama, model dievaluasi menggunakan ulasan asli Pizza Fuzta dari file lokal `Pizza_Fuzta.csv` atau `Fuzta.csv`. Data ini **tidak digunakan untuk training maupun pemilihan model**.

Setelah menghapus teks kosong dan duplikat berdasarkan teks serta label, terdapat **203 ulasan berlabel** dengan distribusi berikut:

| Label     |  Jumlah | Persentase |
| --------- | ------: | ---------: |
| Negative  |      18 |      8,87% |
| Neutral   |      32 |     15,76% |
| Positive  |     153 |     75,37% |
| **Total** | **203** |   **100%** |

File ulasan asli merupakan data mitra dan tidak disertakan dalam repository. Untuk mengulang evaluasi eksternal, siapkan file tersebut secara lokal dengan kolom teks seperti `review_text` dan kolom label seperti `sentiment_label`.

### 3.3 Variabel dan Definisi Target

Variabel utama yang digunakan dalam proses pengolahan data:

| Variabel     | Keterangan                                                                               |
| ------------ | ---------------------------------------------------------------------------------------- |
| `text`       | Teks ulasan asli.                                                                        |
| `label`      | Label sentimen: Negative, Neutral, atau Positive.                                        |
| `source`     | Sumber dataset, misalnya SmSA, NusaX, HoASA, atau GMaps_FnB.                             |
| `language`   | Kode bahasa teks, seperti `ind`, `jav`, `eng`, atau `ind_mixed`.                         |
| `train_only` | Penanda data yang hanya boleh digunakan pada training.                                   |
| `group_id`   | Identitas kelompok untuk menjaga teks duplikat/serupa tetap berada pada split yang sama. |
| `split`      | Pembagian data: train, validation, atau test.                                            |

Mapping label pada model:

| Label    | `label_id` |
| -------- | ---------: |
| Negative |          0 |
| Neutral  |          1 |
| Positive |          2 |

Urutan label harus dipertahankan karena digunakan oleh artefak model dan respons API.

### 3.4 Hasil Validasi dan Distribusi Kelas

Dataset gabungan awal memiliki **25.601 baris**. Setelah pemeriksaan kualitas, penyaringan domain, penanganan duplikat, dan penyelarasan label campuran, tersisa **17.229 baris**. Setelah preprocessing dan deduplikasi ulang, dataset akhir berisi **17.216 baris**.

Distribusi label setelah validasi:

| Label     |     Jumlah | Persentase |
| --------- | ---------: | ---------: |
| Negative  |      3.020 |     17,53% |
| Neutral   |      2.421 |     14,05% |
| Positive  |     11.788 |     68,42% |
| **Total** | **17.229** |   **100%** |

![Distribusi kelas pada dataset setelah validasi](experiments/reports/figures/eda_class_distribution.png)

Kelas Positive merupakan kelas mayoritas, sedangkan Neutral merupakan kelas minoritas. Rasio kelas mayoritas terhadap minoritas sekitar **4,87:1**. Kondisi ini menjadi alasan penggunaan strategi penanganan _class imbalance_ selama training.

### 3.5 Pembagian Dataset

Pembagian benchmark dataset dilakukan secara _stratified_ dan _group-aware_ menggunakan `StratifiedGroupKFold`. Kelompok teks duplikat, teks yang sangat mirip, serta terjemahan paralel NusaX dijaga agar tidak tersebar ke split berbeda.

Data benchmark dibagi dengan proporsi 70% training, 15% validation, dan 15% testing. Data GMaps_FnB ditambahkan hanya ke training. Karena tambahan _train-only_ tersebut, proporsi akhir seluruh baris menjadi:

| Split      |     Jumlah | Persentase dari seluruh data akhir |
| ---------- | ---------: | ---------------------------------: |
| Training   |     14.136 |                             82,11% |
| Validation |      1.529 |                              8,88% |
| Testing    |      1.551 |                              9,01% |
| **Total**  | **17.216** |                           **100%** |

Distribusi kelas setelah split:

| Split      | Negative | Neutral | Positive |  Total |
| ---------- | -------: | ------: | -------: | -----: |
| Training   |    2.257 |   1.942 |    9.937 | 14.136 |
| Validation |      378 |     240 |      911 |  1.529 |
| Testing    |      376 |     238 |      937 |  1.551 |

Angka training yang mencapai 82,11% bukan kesalahan pembagian 70:15:15. Angka tersebut mencakup tambahan GMaps_FnB yang sengaja hanya digunakan pada training.

## 4. Methodology

Alur pengembangan dilakukan dalam tiga tahap notebook: **AS0 Data Preparation → AS1 Training Models → AS2 Voting Ensemble**.

### 4.1 Data Collection and Integration

Data dari SmSA, NusaX-Senti, HoASA, dan GMaps_FnB diseragamkan ke dalam format kolom yang sama. Label diubah menjadi tiga kelas proyek, lalu setiap baris diberi informasi sumber, bahasa, dan penanda kelompok.

GMaps_FnB ditetapkan sebagai `train_only=True` untuk mencegah data tambahan tersebut masuk ke validation atau test set.

### 4.2 Data Quality Assessment

Pemeriksaan kualitas data mencakup:

- Pemeriksaan teks kosong dan label yang tidak termasuk tiga kelas.
- Penyaringan teks terlalu pendek atau terindikasi spam.
- Penghapusan duplikat dan teks dengan konflik label.
- Penyaringan data non-kuliner atau di luar domain hospitality pada sumber yang memerlukannya.
- Penyelarasan ulasan campuran yang tidak sesuai dengan definisi Neutral.
- Pemeriksaan overlap antara dataset training dan ulasan asli Pizza Fuzta untuk mencegah kebocoran data.

### 4.3 Text Preprocessing

Preprocessing dilakukan menggunakan `TextPreprocessor` yang sama pada eksperimen dan deployment. Tahap utama pada varian `classic` adalah:

1. Mengubah HTML entity menjadi karakter yang sesuai.
2. Mengubah teks menjadi lowercase.
3. Menghapus URL dan mention.
4. Mempertahankan isi hashtag dengan menghilangkan simbol `#`.
5. Mengubah emoji menjadi token teks dengan format `emo_<nama_emoji>`.
6. Menghapus tanda baca.
7. Menormalkan huruf yang berulang, misalnya `enaaak` menjadi `enak`.
8. Menormalkan slang menggunakan kamus [Colloquial Indonesian Lexicon](https://github.com/nasalsabila/kamus-alay).
9. Menyeragamkan sejumlah variasi negasi informal seperti `gak`, `nggak`, dan `tdk` menjadi `tidak`.

Stopword tidak dihapus. Kata negasi, istilah menu, kata bahasa Inggris umum, dan kata Jawa yang dilindungi dipertahankan agar informasi penting tidak hilang.

> Fungsi preprocessing dan kamus slang harus konsisten dengan saat training. Perubahan preprocessing dapat mengubah representasi input dan hasil prediksi, sehingga perlu diikuti evaluasi ulang dan, bila diperlukan, training ulang.

### 4.4 Data Splitting and Leakage Prevention

Pencegahan data leakage dilakukan dengan beberapa cara:

- Teks identik dan pasangan teks dengan cosine similarity TF-IDF minimal 0,90 digabungkan ke kelompok yang sama.
- Terjemahan paralel NusaX dengan ID yang sama ditempatkan pada split yang sama.
- Resampling hanya dilakukan pada training set.
- Validation dan test tidak di-resampling.
- GMaps_FnB hanya masuk training.

Pada pemeriksaan akhir AS0, tidak ditemukan kelompok, teks identik, atau ID terjemahan NusaX yang tersebar lintas split. Terdapat pasangan teks dengan kemiripan 0,80–0,90 yang tetap terpisah karena berada di bawah ambang pengelompokan 0,90; hal ini dicatat sebagai diagnostik.

### 4.5 Model Development

Pada tahap AS1, lima keluarga model dibandingkan. Masing-masing model dilatih dengan fitur dan strategi penanganan imbalance yang sesuai.

| Model                  | Pendekatan/Fitur                                       | Strategi terbaik pada validation                        |
| ---------------------- | ------------------------------------------------------ | ------------------------------------------------------- |
| Logistic Regression    | TF-IDF kata dan karakter                               | Random Oversampling                                     |
| Linear SVM             | TF-IDF kata                                            | SMOTE; probabilitas diperoleh melalui kalibrasi sigmoid |
| Complement Naive Bayes | TF-IDF                                                 | Random Oversampling                                     |
| BiLSTM                 | Urutan kata dan embedding yang dilatih dari awal       | Weighted Random Sampler                                 |
| TextCNN                | Urutan kata dan convolution untuk menangkap pola frasa | Smoothed Weighted Loss                                  |

Strategi seperti Class Weight, Random Oversampling, SMOTE, ADASYN, dan weighted sampling/loss dibandingkan sesuai keluarga model. Fitur TF-IDF, vocabulary, serta proses resampling hanya di-_fit_ pada training.

### 4.6 Ensemble and Model Selection

Pada tahap AS2, hasil probabilitas beberapa model dibandingkan melalui konfigurasi single model, soft voting, hard voting, dan soft voting berbobot. Untuk kandidat soft voting berbobot, bobot dievaluasi menggunakan 5-fold cross-validation di dalam validation set: bobot dicari pada empat fold dan dinilai pada fold yang ditahan, lalu bobot akhir dihitung ulang menggunakan seluruh validation set.

Model final yang dibekukan adalah:

**Soft Voting [BiLSTM + Logistic Regression + Linear SVM]**

Pada soft voting, probabilitas dari ketiga model dirata-ratakan, kemudian kelas dengan probabilitas tertinggi dipilih sebagai hasil prediksi.

Pemilihan model menggunakan skor seleksi berbasis validation Macro-F1. Kandidat yang tertinggal kurang dari 0,005 dari skor tertinggi dianggap setara secara praktis. Di antara kandidat yang memenuhi batas tersebut, aturan seleksi memprioritaskan jumlah anggota lebih sedikit, konfigurasi tanpa bobot tambahan, lalu dependensi yang lebih sederhana.

Konfigurasi final tetap membutuhkan PyTorch karena salah satu anggotanya adalah BiLSTM. Model dipilih berdasarkan validation set, bukan berdasarkan skor test. Setelah konfigurasi final dibekukan, test set digunakan hanya untuk evaluasi akhir.

## 5. Project Sentiment Analysis

### 5.1 Final Model

| Komponen          | Konfigurasi                               |
| ----------------- | ----------------------------------------- |
| Model final       | Soft Voting Ensemble                      |
| Anggota           | BiLSTM + Logistic Regression + Linear SVM |
| Metode voting     | Soft voting, rata-rata probabilitas       |
| Jumlah kelas      | 3: Negative, Neutral, Positive            |
| Model Transformer | Tidak digunakan                           |
| Model version     | `20261211-67fd3f`                         |
| Waktu pembekuan   | 11 Desember 2026                          |

Model TextCNN dan Complement Naive Bayes ikut dievaluasi pada tahap eksperimen, tetapi tidak termasuk konfigurasi final yang digunakan pada deployment.

### 5.2 Evaluation Results

**Hasil validation dan test untuk konfigurasi final:**

| Set        | Accuracy | Macro-F1 | Macro-Precision | Macro-Recall |
| ---------- | -------: | -------: | --------------: | -----------: |
| Validation |   0,9104 |   0,8799 |          0,8889 |       0,8729 |
| Test       |   0,8962 |   0,8593 |          0,8649 |       0,8551 |

**F1-score per kelas pada test set:**

| Kelas    | Precision | Recall | F1-score |
| -------- | --------: | -----: | -------: |
| Negative |    0,8228 | 0,8644 |   0,8431 |
| Neutral  |    0,8295 | 0,7563 |   0,7912 |
| Positive |    0,9425 | 0,9445 |   0,9435 |

![Confusion matrix model final pada test set](experiments/reports/figures/as2_test_confusion_matrices.png)

**Evaluasi eksternal pada ulasan asli Pizza Fuzta (203 ulasan):**

| Metrik          |  Hasil |
| --------------- | -----: |
| Accuracy        | 0,8867 |
| Macro-F1        | 0,7997 |
| Macro-Precision | 0,7797 |
| Macro-Recall    | 0,8429 |
| F1 Negative     | 0,7556 |
| F1 Neutral      | 0,7000 |
| F1 Positive     | 0,9435 |

![Confusion matrix evaluasi eksternal Pizza Fuzta](experiments/reports/figures/as2_fuzta_confusion_final.png)

Hasil eksternal menunjukkan bahwa model dapat digunakan pada ulasan Pizza Fuzta, tetapi performa per kelas masih berbeda. Jumlah ulasan Negative dan Neutral pada data eksternal relatif sedikit, sehingga metrik kelas tersebut dapat berubah cukup besar ketika beberapa prediksi berubah.

### 5.3 Statistical Comparison and Error Analysis

Pengujian berpasangan pada test set tidak menemukan perbedaan yang bermakna antara konfigurasi final dan BiLSTM tunggal, maupun antara konfigurasi final dan hard voting yang dibandingkan. Oleh karena itu, hasil ini tidak digunakan untuk mengklaim bahwa ensemble secara statistik lebih unggul dari setiap alternatif.

Error analysis pada konfigurasi final menunjukkan:

- Error rate keseluruhan pada test set: 10,38%.
- Error rate pada ulasan yang mengandung negasi: 13,23%, dibandingkan 7,45% pada teks tanpa negasi.
- Error rate pada ulasan dengan kata kontras: 14,60%, dibandingkan 9,09% pada teks tanpa kata kontras.

Temuan tersebut menunjukkan bahwa kalimat dengan negasi dan kontras, misalnya pola "enak, tetapi ...", masih menjadi tantangan bagi model.

### 5.4 Inference Consistency and Speed

Pada uji konsistensi deployment di notebook AS2:

- Teks hasil preprocessing deployment identik 100% dengan teks hasil preprocessing evaluasi.
- Prediksi deployment identik 100% dengan prediksi evaluasi test.
- Kecepatan inferensi yang tercatat sekitar **1,84 ms per ulasan pada pemrosesan batch di CPU**.
- Pemanggilan satu ulasan per request dalam pengujian lokal tercatat sekitar 11,09 ms per ulasan.

Angka waktu tersebut merupakan hasil pengujian inferensi lokal di dalam proses Python, bukan jaminan latensi end-to-end ketika API diakses melalui jaringan.

### 5.5 Technology Stack

| Teknologi                       | Kegunaan                                                                      |
| ------------------------------- | ----------------------------------------------------------------------------- |
| Python                          | Bahasa pemrograman utama                                                      |
| Pandas dan NumPy                | Pengolahan data dan komputasi numerik                                         |
| Scikit-learn                    | TF-IDF, Logistic Regression, Linear SVM, evaluasi, dan kalibrasi probabilitas |
| Imbalanced-learn                | Pipeline dan strategi penanganan class imbalance                              |
| PyTorch                         | Pengembangan dan inferensi model BiLSTM                                       |
| Emoji                           | Normalisasi emoji menjadi token teks                                          |
| FastAPI                         | Penyedia REST API untuk inferensi                                             |
| Uvicorn                         | Menjalankan server FastAPI                                                    |
| Matplotlib dan Seaborn          | Visualisasi EDA dan hasil evaluasi                                            |
| Jupyter Notebook / Google Colab | Eksperimen dan training model                                                 |
| Joblib                          | Penyimpanan pipeline Scikit-learn                                             |

### 5.6 Project Structure

```text
pizza-fuzta-sentiment/
│
├── README.md
├── HANDOVER_CHECKLIST.md
├── .gitignore
│
├── deployment/
│   └── sentiment_service/
│       ├── main.py
│       ├── model.py
│       ├── preprocessing.py
│       ├── requirements.txt
│       ├── MODEL_CARD.md
│       ├── artifacts/
│       │   ├── ensemble_config.json
│       │   ├── preprocessor.json
│       │   ├── versions.json
│       │   ├── requirements-lock.txt
│       │   ├── SHA256SUMS
│       │   └── models/
│       │       ├── registry.json
│       │       ├── bilstm.pt
│       │       ├── bilstm.json
│       │       ├── vocab.json
│       │       ├── logreg.joblib
│       │       └── linear_svm.joblib
│       └── tests/
│           ├── test_service.py
│           └── sample_requests.json
│
├── experiments/
│   ├── README.md
│   ├── sentiment_model.py
│   ├── AS0_data_preparation.ipynb
│   ├── AS1_train_models.ipynb
│   ├── AS2_voting_ensemble.ipynb
│   └── reports/
│       ├── processed/
│       ├── as1/
│       ├── as2/
│       └── figures/
│
└── tools/
    └── build_handover.py
```

Keterangan:

- `deployment/sentiment_service/` berisi paket inferensi final yang digunakan oleh backend.
- `experiments/` berisi notebook dan laporan eksperimen. Folder ini digunakan untuk training dan evaluasi, bukan untuk menjalankan API produksi.
- `tools/build_handover.py` membantu membangun dan memverifikasi kesesuaian paket eksperimen dengan paket deployment.
- Worker di `main.py` memakai model dari `artifacts/`. Untuk menjalankan FastAPI, salin tiga berkas biner dari folder worker sebelum memeriksa checksum di bagian 6.5. Jalankan dari `sentiment-analysis/`.

```bash
cp artifacts/models/*.pt artifacts/models/*.joblib deployment/sentiment_service/artifacts/models/
```

## 6. Installation & Setup

Bagian ini menjelaskan dua kebutuhan yang berbeda: menjalankan ulang eksperimen model dan menyiapkan paket inferensi untuk digunakan aplikasi. **Training tidak diperlukan untuk menjalankan layanan inferensi**, karena model final sudah disimpan dalam artefak.

### 6.1 Reproducing the Experiments

Eksperimen dikembangkan menggunakan Google Colab dan Google Drive. Urutan notebook:

1. `AS0_data_preparation.ipynb` — mengintegrasikan dataset, memvalidasi kualitas data, melakukan EDA, preprocessing, dan pembagian data.
2. `AS1_train_models.ipynb` — melatih lima keluarga model dan menyimpan model terbaik setiap keluarga.
3. `AS2_voting_ensemble.ipynb` — membandingkan konfigurasi voting, memilih model final berdasarkan validation set, mengevaluasi test dan data eksternal, lalu membangun artefak deployment.

Untuk mengulang eksperimen:

- Siapkan struktur folder Google Drive sesuai petunjuk pada `experiments/README.md`.
- Letakkan `sentiment_model.py` pada folder kerja yang digunakan notebook.
- Jalankan AS0, AS1, dan AS2 secara berurutan.
- Gunakan **Runtime > Restart session** sebelum menjalankan notebook berikutnya agar modul Python tidak menggunakan versi lama yang masih tersimpan di memori.
- File ulasan asli Pizza Fuzta (`Pizza_Fuzta.csv`) hanya diperlukan untuk mengulang evaluasi eksternal. File tersebut merupakan data mitra dan tidak disertakan dalam repository.

### 6.2 Inference Service Requirements

Paket inferensi berada di `deployment/sentiment_service/`. Lingkungan training yang tercatat menggunakan Python **3.13.18**. Gunakan versi Python minor yang sama dan pertahankan versi dependency utama, khususnya Scikit-learn dan PyTorch, agar artefak model dapat dimuat secara konsisten.

| Komponen         | Versi yang tercatat |
| ---------------- | ------------------: |
| Python           |             3.13.18 |
| NumPy            |               2.4.6 |
| Scikit-learn     |               1.6.1 |
| PyTorch          |              2.14.1 |
| imbalanced-learn |              0.14.2 |
| Joblib           |               1.6.0 |
| emoji            |              2.16.0 |
| FastAPI          |             0.165.0 |
| Uvicorn          |              0.55.0 |
| Pydantic         |              2.14.4 |

Versi dependency model tercatat di `deployment/sentiment_service/artifacts/versions.json` dan `requirements-lock.txt`. Dependency layanan API tercantum di `deployment/sentiment_service/requirements.txt`. TensorFlow tidak digunakan.

### 6.3 Create Virtual Environment

Jalankan perintah dari folder `deployment/sentiment_service/`.

**Linux/macOS:**

```bash
python -m venv .venv
source .venv/bin/activate
```

**Windows PowerShell:**

```powershell
py -m venv .venv
.\.venv\Scripts\Activate.ps1
```

### 6.4 Install Dependencies

```bash
python -m pip install --upgrade pip
pip install -r requirements.txt
```

Untuk lingkungan CPU, gunakan wheel PyTorch CPU yang sesuai dengan versi Python dan platform. Instruksi pemasangan PyTorch CPU juga dicantumkan sebagai komentar di `requirements.txt`.

### 6.5 Verify Artifact Integrity

File checksum berada di `deployment/sentiment_service/artifacts/SHA256SUMS`.

**Linux:**

```bash
cd artifacts
sha256sum -c SHA256SUMS
cd ..
```

**Windows PowerShell** (jalankan dari folder `deployment/sentiment_service/`):

```powershell
Get-Content .\artifacts\SHA256SUMS | ForEach-Object {
    $parts = $_ -split '\s+', 2
    $expected = $parts[0]
    $relative = $parts[1].Trim()
    $file = Join-Path '.\artifacts' $relative
    $actual = (Get-FileHash -Algorithm SHA256 $file).Hash.ToLower()
    if ($actual -ne $expected) {
        throw "Checksum mismatch: $relative"
    }
    Write-Host "OK $relative"
}
```

Jangan gunakan artefak apabila pemeriksaan checksum gagal. Periksa kembali paket model yang diterima.

### 6.6 Run Service Tests

Dari folder `deployment/sentiment_service/`, jalankan:

```bash
python tests/test_service.py
```

Pengujian mencakup health check, prediksi satu ulasan, validasi teks tidak valid, pemrosesan batch, dan konsistensi hasil prediksi single dengan batch. Skrip menggunakan `fastapi.testclient.TestClient`; pada environment baru, pastikan dependency pendukung test client (`httpx`) tersedia dan versinya kompatibel dengan FastAPI/Starlette yang digunakan.

## 7. How to Run

### 7.1 Run the FastAPI Service

Dari folder `deployment/sentiment_service/`, jalankan:

```bash
uvicorn main:app --host 127.0.0.1 --port 8001
```

Server lokal dapat diakses melalui `http://127.0.0.1:8001`. Dokumentasi interaktif FastAPI tersedia di `http://127.0.0.1:8001/docs` selama server berjalan.

Untuk container atau jaringan internal, host dapat disesuaikan menjadi `0.0.0.0` mengikuti konfigurasi jaringan. Jangan membuka layanan ke internet publik tanpa autentikasi dan pembatasan akses yang sesuai.

Model dimuat saat aplikasi dimulai. Tidak ada proses training ketika server berjalan. Secara default, artefak dibaca dari folder `artifacts/` yang berada di samping `model.py`. Lokasi artefak dapat diubah melalui environment variable `SENTIMENT_ARTIFACT_DIR`.

### 7.2 Health Check

```bash
curl http://127.0.0.1:8001/sentiment/health
```

Endpoint:

```http
GET /sentiment/health
```

Contoh respons:

```json
{
    "status": "ok",
    "model_version": "20261211-67fd3f",
    "method": "soft",
    "members": ["bilstm", "logreg", "linear_svm"],
    "labels": ["negative", "neutral", "positive"]
}
```

Simpan `model_version` bersama hasil prediksi di database agar hasil klasifikasi dapat ditelusuri ketika model diperbarui.

### 7.3 Predict One Review

Endpoint:

```http
POST /sentiment/predict
Content-Type: application/json
```

Request:

```json
{
    "text": "Pizzanya enak banget, kejunya melimpah dan pelayanannya ramah! 😍"
}
```

Contoh pemanggilan:

```bash
curl -X POST http://127.0.0.1:8001/sentiment/predict \
  -H "Content-Type: application/json" \
  -d '{"text":"Pizzanya enak banget, kejunya melimpah dan pelayanannya ramah! 😍"}'
```

Contoh hasil prediksi untuk input pengujian tersebut:

```json
{
    "text": "Pizzanya enak banget, kejunya melimpah dan pelayanannya ramah! 😍",
    "clean_text": "pizzanya enak banget kejunya melimpah dan pelayanannya ramah emo_wajah_tersenyum_lebar_bermata_hati",
    "sentiment": "positive",
    "label_id": 2,
    "confidence": 0.9882,
    "probabilities": {
        "negative": 0.0004,
        "neutral": 0.0114,
        "positive": 0.9882
    },
    "method": "soft",
    "model_version": "20261211-67fd3f"
}
```

Nilai pada contoh tersebut merupakan hasil satu input pengujian, bukan metrik akurasi keseluruhan model.

| Field           | Keterangan                                                                    |
| --------------- | ----------------------------------------------------------------------------- |
| `text`          | Teks ulasan asli.                                                             |
| `clean_text`    | Teks setelah preprocessing.                                                   |
| `sentiment`     | Label prediksi: `negative`, `neutral`, atau `positive`.                       |
| `label_id`      | ID kelas: 0, 1, atau 2.                                                       |
| `confidence`    | Skor untuk kelas terpilih; gunakan sebagai petunjuk, bukan jaminan kebenaran. |
| `probabilities` | Skor probabilitas untuk setiap kelas dari konfigurasi model.                  |
| `method`        | Metode ensemble yang digunakan.                                               |
| `model_version` | Versi model yang menghasilkan prediksi.                                       |

### 7.4 Predict Multiple Reviews

Endpoint:

```http
POST /sentiment/predict-batch
Content-Type: application/json
```

Request:

```json
{
    "texts": ["Pizzanya enak banget!", "Pesanan datang dingin dan terlambat."]
}
```

Contoh pemanggilan:

```bash
curl -X POST http://127.0.0.1:8001/sentiment/predict-batch \
  -H "Content-Type: application/json" \
  -d '{"texts":["Pizzanya enak!","Pesanan datang dingin dan terlambat."]}'
```

Batch menerima 1–1.000 teks. Urutan hasil mengikuti urutan input. Item tidak valid menghasilkan objek dengan field `error` tanpa menggagalkan item lain dalam batch. Backend pemanggil wajib memeriksa field `error` pada setiap item.

### 7.5 Use as a Python Library

Untuk pemanggilan langsung melalui Python, jalankan dari folder `deployment/sentiment_service/`:

```python
from model import predict_sentiment, predict_batch

single_result = predict_sentiment(
    "Pizzanya enak, kejunya melimpah!"
)

batch_result = predict_batch([
    "Pizzanya enak banget!",
    "Pesanan datang terlambat dan sudah dingin."
])
```

Model dimuat satu kali dan digunakan kembali untuk pemanggilan berikutnya.

### 7.6 Laravel Integration

Backend Laravel dapat mengirimkan teks ulasan ke endpoint `/sentiment/predict` melalui HTTP request. Contoh berikut merupakan pola integrasi; URL layanan, timeout, penanganan error, dan penyimpanan hasil perlu disesuaikan serta diuji bersama tim FS/AE.

```php
$res = Http::timeout(10)->post(
    config('services.sentiment.url').'/sentiment/predict',
    ['text' => $review]
);

if ($res->successful()) {
    $hasil = $res->json();
    // Gunakan $hasil['sentiment'], $hasil['confidence'], dan $hasil['model_version'].
} else {
    // Tangani kegagalan request sesuai mekanisme aplikasi.
}
```

Simpan setidaknya teks ulasan, label hasil prediksi, waktu pemrosesan, dan `model_version` sesuai rancangan database aplikasi.

### 7.7 Input Validation

| Kondisi                                          | Penanganan                                                      |
| ------------------------------------------------ | --------------------------------------------------------------- |
| Input bukan string atau teks kosong              | HTTP 422 pada prediksi satu teks; item `error` pada batch.      |
| Teks tidak menyisakan kata setelah preprocessing | HTTP 422 atau item `error`.                                     |
| Field `text` atau `texts` tidak tersedia         | HTTP 422 melalui validasi request.                              |
| Batch kosong                                     | HTTP 422.                                                       |
| Batch lebih dari 1.000 item                      | HTTP 422.                                                       |
| Teks lebih dari 5.000 karakter                   | Dipotong otomatis menjadi 5.000 karakter sebelum preprocessing. |

### 7.8 Troubleshooting

| Gejala                                  | Kemungkinan penyebab                                    | Solusi                                                                               |
| --------------------------------------- | ------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| Peringatan perbedaan versi Scikit-learn | Versi instalasi berbeda dari versi training             | Gunakan versi pada `requirements.txt` di virtual environment baru.                   |
| `ImportError` terkait `emoji`           | Paket `emoji` belum terpasang                           | Instal dependency sesuai `requirements.txt`.                                         |
| `ModuleNotFoundError: torch`            | PyTorch belum terpasang                                 | Instal PyTorch sesuai versi dan platform yang digunakan.                             |
| Error arsitektur atau bobot tidak cocok | Kode dan artefak berasal dari paket berbeda             | Gunakan `model.py` dan seluruh artefak dari versi handover yang sama.                |
| Checksum gagal                          | Artefak rusak, tidak lengkap, atau berubah              | Unduh ulang paket dan periksa kembali SHA256.                                        |
| API tidak dapat diakses                 | Server belum aktif atau host/port salah                 | Periksa proses Uvicorn dan konfigurasi jaringan.                                     |
| TestClient gagal di-import              | Dependency `httpx` belum tersedia atau tidak kompatibel | Pasang versi `httpx` yang sesuai dengan FastAPI/Starlette, lalu jalankan ulang test. |

### 7.9 Limitations, Security, and References

**Batasan model dan operasional:**

- Dataset didominasi ulasan Positive. Oleh karena itu, Accuracy tidak cukup untuk menilai performa; Macro-F1 dan metrik per kelas juga perlu diperhatikan.
- Kelas Neutral lebih sulit diprediksi. F1 Neutral pada test adalah 0,7912 dan pada evaluasi eksternal Pizza Fuzta adalah 0,7000.
- Evaluasi eksternal hanya mencakup 203 ulasan, dengan 18 ulasan Negative. Metrik per kelas perlu dibaca secara hati-hati.
- Ulasan dengan negasi, kata kontras, teks sangat pendek, bahasa campuran, atau teks informasional tanpa opini eksplisit masih dapat menghasilkan prediksi yang kurang tepat.
- Model difokuskan pada ulasan makanan/restoran/hospitality, terutama bahasa Indonesia dengan sebagian bahasa Jawa dan Inggris; model tidak ditujukan sebagai classifier sentimen umum untuk semua topik.
- `confidence` merupakan skor keluaran probabilitas model, bukan jaminan prediksi benar atau probabilitas kebenaran yang sudah terkalibrasi.
- Pengujian statistik pada test tidak menunjukkan perbedaan bermakna antara ensemble final dan model tunggal terbaik atau hard voting yang dibandingkan. Karena itu, dokumentasi tidak mengklaim ensemble terbukti unggul secara statistik.
- Implementasi FastAPI saat ini belum memiliki autentikasi maupun rate limiting. Batasi layanan pada jaringan internal atau tambahkan autentikasi, pembatasan akses, HTTPS, dan monitoring sebelum digunakan di lingkungan produksi.
- Nama endpoint, port, URL layanan, timeout, dan mekanisme penyimpanan hasil perlu disepakati bersama tim FS/AE sebelum integrasi final.

**Dokumentasi internal:**

- `deployment/sentiment_service/MODEL_CARD.md` — konfigurasi final, metrik evaluasi, lingkungan training, dan batasan model.
- `experiments/README.md` — cara mengulang eksperimen AS0–AS2.
- `HANDOVER_CHECKLIST.md` — pemeriksaan paket dan proses serah-terima.
- `deployment/sentiment_service/artifacts/ensemble_config.json` — konfigurasi ensemble final.
- `deployment/sentiment_service/artifacts/versions.json` — versi lingkungan training.
- `deployment/sentiment_service/artifacts/SHA256SUMS` — checksum artefak model.
- `deployment/sentiment_service/tests/test_service.py` — pengujian layanan.
- `deployment/sentiment_service/tests/sample_requests.json` — contoh input valid dan tidak valid.

**Sumber dataset dan preprocessing:**

- [IndoNLU / SmSA / HoASA](https://github.com/IndoNLP/indonlu)
- [NusaX-Senti](https://github.com/IndoNLP/nusax)
- [FoodSense](https://github.com/athiazhr/foodsense-app)
- [GeoSentimenPadang](https://github.com/RozhakDev/GeoSentimenPadang)
- [Zenodo record 19238471](https://zenodo.org/records/19238471)
- [Colloquial Indonesian Lexicon / Kamus Alay](https://github.com/nasalsabila/kamus-alay)
