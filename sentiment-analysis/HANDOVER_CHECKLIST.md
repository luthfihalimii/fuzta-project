# Checklist serah-terima: Sentiment Analysis Pizza Fuzta

Centang berurutan. Jangan lanjut ke bagian berikutnya sebelum bagian sebelumnya selesai.

## A. Menyusun paket (DS/AE, di Colab, sekitar 5 menit)

Prasyarat: AS0, AS1, AS2 sudah selesai tanpa error, dan `reports/as2/summary.txt` ada.

- [ ] Unggah folder `pizza-fuzta-sentiment` ini ke Drive (atau `/content`) lalu jalankan:
      `!python tools/build_handover.py --project /content/drive/MyDrive/pizza_fuzta_sentiment --verify`
- [ ] Output berakhir `SELESAI` dan memuat baris `[5a]`, `[5b]`, `[5c] ... 100.0000%`, dan `[6]`. Bila ada `[GAGAL]`, jangan serahkan paket; kirim pesan error ke DS.
- [ ] `deployment/sentiment_service/artifacts/` hanya berisi model yang tertulis di `ensemble_config.json` (`members`), tanpa model lain.
- [ ] `deployment/sentiment_service/requirements.txt` terisi versi dari `versions.json` (bukan versi lain).
- [ ] Jalankan `cd deployment/sentiment_service && python tests/test_service.py`: semua baris `[ok]`, diakhiri "Semua uji lolos".
- [ ] Buka `MODEL_CARD.md`: angka sama dengan `reports/as2/summary.txt` (versi model, Macro-F1 test, Pizza Fuzta).

## B. Isi untuk GitHub (branch baru, mis. `feat/sentiment-final`)

Unggah:

- [ ] seluruh repo ini (`deployment/`, `experiments/`, `tools/`, `README.md`, `HANDOVER_CHECKLIST.md`, `.gitignore`)
- [ ] `deployment/sentiment_service/artifacts/`: file kecil (`ensemble_config.json`, `preprocessor.json`, `versions.json`, `requirements-lock.txt`, `SHA256SUMS`, `models/registry.json`, `models/*.json`)
- [ ] notebook AS0-AS2 yang sudah dijalankan (output boleh tetap ada sebagai bukti hasil)

TIDAK diunggah:

- [ ] `Pizza_Fuzta.csv`, folder `data/`, `raw_cache/`, dan CSV hasil prediksi/dataset (data pemilik dan data sumber)
- [ ] token Telegram, kata sandi database, kunci API, file `.env`
- [ ] file `.pt` dan `.joblib` (kecuali tim sepakat menyimpannya di Git; lihat catatan di `.gitignore`)
- [ ] folder `.venv` dan `__pycache__`
- [ ] `git status` dibaca sebelum commit; `build_handover.py` baris `[6]` sudah memindai token dan kunci, tetapi baca sendiri sekali lagi.

## C. Dikirim ke Kikin (AE): lewat Drive atau GitHub Release

- [ ] satu zip `sentiment_service` (folder `deployment/sentiment_service/` LENGKAP termasuk `artifacts/models/*.pt` dan `*.joblib`)
- [ ] versi Python yang dipakai (baris kedua `requirements.txt`) dan `artifacts/requirements-lock.txt`
- [ ] beri tahu: jalankan `sha256sum -c SHA256SUMS` di folder `artifacts/` setelah mengunduh
- [ ] beri tahu: model tidak perlu training ulang; Python harus minor yang sama; jangan ganti versi scikit-learn
- [ ] jangan kirim `.venv` (terikat mesin dan versi Python, ukurannya besar); cukup `requirements.txt`
- [ ] sepakati nama endpoint, port, dan lokasi layanan (nama di `main.py` baru usulan)
- [ ] beri tahu bahwa `model_version` di `/sentiment/health` perlu disimpan bersama hasil prediksi

## D. Diberikan ke tim FS: tidak perlu artefak

- [ ] `deployment/sentiment_service/README.md` (bagian "Kontrak API", format respons, tabel error)
- [ ] `deployment/sentiment_service/tests/sample_requests.json` (contoh input valid dan tidak valid)
- [ ] `MODEL_CARD.md` (apa arti `confidence`, batasan model)
- [ ] URL layanan dari Kikin setelah di-deploy
- [ ] pesan inti: `/predict-batch` bisa berisi item `error` tanpa menggagalkan batch; simpan `model_version`; model hanya tiga kelas

## E. Pemeriksaan akhir

- [ ] Mesin yang bersih (bukan mesin DS) berhasil: venv baru, `pip install -r requirements.txt`, `python tests/test_service.py` lolos
- [ ] Angka di laporan dan README sama persis dengan `reports/as2/summary.txt` dari run resmi, bukan angka lama atau angka uji
- [ ] Laporan jujur soal hasil: lihat `significance_test.csv`; bila ensemble tidak berbeda bermakna dari model tunggal, tulis apa adanya
- [ ] Data dan kredensial tidak ada di repo (`git ls-files | grep -i -E "fuzta|\.env|token"` kosong)
