# Pizza Fuzta: Sentiment Analysis (tanpa Transformer)

Analisis sentimen ulasan pelanggan Pizza Fuzta (negative / neutral / positive), Capstone Asah 2026, tim A26-CS173.
Model final berupa ensemble voting dari model Machine Learning dan Deep Learning klasik. Hasilnya ada di `deployment/sentiment_service/MODEL_CARD.md`.

## Peta repo
```
pizza-fuzta-sentiment/
├── deployment/sentiment_service/   <- YANG DI-DEPLOY (satu model final)
│   ├── main.py  model.py  preprocessing.py  requirements.txt  README.md  MODEL_CARD.md
│   ├── artifacts/                  <- model terpilih saja + konfigurasi + versions.json + SHA256SUMS
│   └── tests/
├── experiments/                    <- catatan eksperimen (notebook AS0-AS2, laporan). Bukan untuk deploy
├── tools/build_handover.py         <- menyusun paket di atas dari hasil run, lalu memverifikasinya
├── HANDOVER_CHECKLIST.md           <- daftar periksa serah-terima
└── .gitignore                      <- data pemilik dan kredensial tidak boleh masuk
```

## Siapa membaca apa
| Peran | Mulai dari |
|---|---|
| FS (Laravel/Vue) | `deployment/sentiment_service/README.md`, bagian "Kontrak API" |
| AE (FastAPI, Kikin) | `deployment/sentiment_service/` seluruhnya |
| DS/AE (mengulang eksperimen) | `experiments/README.md` |

## Alasan struktur (berbeda sedikit dari arahan awal)
- **Satu folder deployment, bukan satu folder per model.** Model final adalah satu ensemble yang menggabungkan beberapa anggota; memisahkannya berarti FS harus memanggil beberapa layanan dan menggabungkan suara sendiri.
- **`main.py`, `model.py`, `preprocessing.py` memakai huruf kecil.** Itu konvensi Python dan menghindari perbedaan perilaku antara Windows dan Linux; isinya sesuai arahan (titik masuk, model, preprocessing). Nama bisa diganti bila tim lebih suka `Main.py`/`Model.py`, asal `uvicorn main:app` dan baris `import` ikut diubah.
- **Hanya model terpilih yang masuk paket deployment.** Model yang diuji tetapi tidak dipilih hanya ada sebagai catatan di `experiments/reports/`.
- **Model biner tidak disimpan di Git secara default** (lihat `.gitignore`): file `.pt`/`.joblib` terikat versi library dan berubah tiap training ulang. Kirim lewat Drive/GitHub Release bersama `SHA256SUMS`.
