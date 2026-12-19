# experiments: milik tim DS/AE, bukan untuk di-deploy

Berisi catatan lengkap eksperimen: tiga notebook (`AS0` data, `AS1` latih model, `AS2` voting dan evaluasi), `sentiment_model.py`
yang diimpor notebook, dan laporan di `reports/` (ringkasan, metrik, uji signifikansi, gambar).
**Tim FS tidak perlu membuka folder ini.** Model yang dipakai aplikasi ada di `../deployment/sentiment_service/`.

Notebook dijalankan dengan struktur folder proyek di Google Drive (`data/`, `artifacts/`, `reports/`), bukan dari folder repo ini.
Untuk mengulang eksperimen, salin notebook dan `sentiment_model.py` ke folder proyek, letakkan `data/Pizza_Fuzta.csv`, lalu jalankan AS0, AS1, AS2
berurutan dengan **Runtime > Restart session** sebelum tiap notebook. `Pizza_Fuzta.csv` adalah data pemilik dan tidak disimpan di repo.

`sentiment_model.py` di sini adalah sumber kode eksperimen. Kode deployment (`preprocessing.py` + `model.py`) berasal dari file yang sama dan
`tools/build_handover.py --verify` membuktikan keduanya menghasilkan prediksi identik. Bila `sentiment_model.py` diubah, bangun ulang paket dan jalankan verifikasi.
