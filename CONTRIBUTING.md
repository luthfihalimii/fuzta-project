# Panduan Kontribusi

Repositori ini adalah aplikasi Pizza Fuzta untuk capstone Asah 2026 tim A26-CS173.
Branch `main` terlindungi ruleset: semua perubahan masuk lewat pull request.

## Alur kerja

1. Buat branch dari `main` terbaru dengan penamaan:
    - `feat/<nama-fitur>` untuk fitur baru
    - `fix/<nama-bug>` untuk perbaikan bug
    - `docs/<topik>` untuk dokumentasi
    - `chore/<topik>` untuk pekerjaan pendukung
2. Kerjakan perubahan di branch tersebut. Jangan push langsung ke `main`.
3. Jalankan pemeriksaan lokal sebelum membuka pull request:

    ```bash
    composer ci:check
    ```

4. Buka pull request ke `main`, isi templatenya, dan minta review minimal satu anggota tim.
5. Pull request bisa di-merge (squash) setelah CI hijau, ada approval, dan semua percakapan review selesai.
6. Branch otomatis terhapus setelah merge.

## Format commit

Gunakan Conventional Commits:

```text
feat(pos): tambah pembayaran QRIS
fix(stok): perbaiki perhitungan sisa bahan
docs: perbarui panduan struktur database
chore(deps): perbarui laravel ke 13.44.1
```

## Aturan penting

- Jangan commit file `.env`, kunci API, kata sandi, atau data produksi. Secret scanning dan push protection aktif di repositori ini.
- Perubahan skema database wajib lewat migration Laravel, bukan mengubah database produksi langsung.
- Data historis dan hasil olahan Data Science/AI Engineering ditaruh di schema `mart`, bukan tabel aplikasi di `public`.
- File `AGENTS.md`, `DESIGN.md`, dan `PRD.md` adalah rujukan utama arsitektur dan desain; baca sebelum mengubah area terkait.
