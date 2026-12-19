#!/usr/bin/env python3
"""
build_handover.py: menyusun paket serah-terima dari folder proyek hasil run AS0-AS2.

Membaca file ASLI hasil run (tidak menebak nama file / versi), lalu:
  1. menyalin HANYA model yang dipilih AS2 ke deployment/sentiment_service/artifacts/
  2. menulis requirements.txt dari artifacts/versions.json (versi saat training)
  3. menyalin notebook + laporan ke experiments/ (tanpa data mentah dan tanpa Pizza_Fuzta.csv)
  4. menulis MODEL_CARD.md dan SHA256SUMS dari ensemble_config.json
  5. (--verify) membuktikan kode deployment menghasilkan prediksi IDENTIK dengan kode eksperimen
  6. memindai paket: gagal bila ada data pemilik, .env, atau pola token/kunci

Pemakaian (Colab, Drive sudah di-mount; folder repo ini ada di Drive atau /content):
    python tools/build_handover.py --project /content/drive/MyDrive/pizza_fuzta_sentiment --verify
"""
import argparse
import hashlib
import importlib.util
import json
import re
import shutil
import sys
from datetime import datetime
from pathlib import Path

REPO = Path(__file__).resolve().parents[1]
SERVICE = REPO / "deployment" / "sentiment_service"
EXPER = REPO / "experiments"
NOTEBOOKS = ["AS0_data_preparation.ipynb", "AS1_train_models.ipynb", "AS2_voting_ensemble.ipynb"]
FORBIDDEN_NAMES = {"Pizza_Fuzta.csv", "Fuzta.csv", ".env"}
SECRET_PATTERNS = {
    "token Telegram": re.compile(r"\b\d{8,10}:[A-Za-z0-9_-]{35}\b"),
    "kunci API/secret": re.compile(r"(?i)\b(api[_-]?key|secret|passwd|password|token)\b\s*[:=]\s*['\"][^'\"\s]{8,}['\"]"),
    "kunci privat": re.compile(r"-----BEGIN [A-Z ]*PRIVATE KEY-----"),
}
# versi paket web yang diuji bersama kode ini (dipakai bila paket tidak terpasang di mesin pembuat)
WEB_TESTED = {"fastapi": "0.167.0", "uvicorn": "0.54.0", "pydantic": "2.13.5"}


def die(msg):
    print(f"\n[GAGAL] {msg}")
    sys.exit(1)


def sha256(path):
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(1 << 20), b""):
            h.update(chunk)
    return h.hexdigest()


def load_json(path):
    if not path.exists():
        die(f"{path} tidak ditemukan. Pastikan AS0, AS1, dan AS2 sudah selesai tanpa error.")
    return json.loads(path.read_text(encoding="utf-8"))


def copy(src, dst):
    dst.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(src, dst)


# ----------------------------------------------------------------------------- 1. artefak deployment
def build_artifacts(project):
    art = project / "artifacts"
    cfg = load_json(art / "ensemble_config.json")
    reg = load_json(art / "models" / "registry.json")
    versions = load_json(art / "versions.json")
    members = list(cfg["members"])
    missing = [m for m in members if m not in reg]
    if missing:
        die(f"Anggota ensemble {missing} tidak ada di registry.json.")

    out = SERVICE / "artifacts"
    if out.exists():
        shutil.rmtree(out)
    (out / "models").mkdir(parents=True)
    pruned, copied = {}, []
    for m in members:
        spec = reg[m]
        files = [spec["file"]] if spec["type"] == "sklearn" else [spec["weights"], spec["config"], spec["vocab"]]
        for rel in files:
            src = art / rel
            if not src.exists():
                die(f"File model {src} tidak ada.")
            copy(src, out / rel)
            copied.append(rel)
        pruned[m] = spec
    (out / "models" / "registry.json").write_text(json.dumps(pruned, indent=2, ensure_ascii=False), encoding="utf-8")
    for name in ["ensemble_config.json", "preprocessor.json", "versions.json", "requirements-lock.txt"]:
        if (art / name).exists():
            copy(art / name, out / name)
        elif name != "requirements-lock.txt":
            die(f"{art / name} tidak ditemukan.")
    sums = []
    for p in sorted(out.rglob("*")):
        if p.is_file() and p.name != "SHA256SUMS":
            sums.append(f"{sha256(p)}  {p.relative_to(out).as_posix()}")
    (out / "SHA256SUMS").write_text("\n".join(sums) + "\n", encoding="utf-8")
    print(f"[1] artefak deployment: anggota {members}; {len(sums)} file; model lain (tidak terpilih) TIDAK disalin")
    return cfg, pruned, versions


# ----------------------------------------------------------------------------- 2. requirements
def installed(pkg):
    try:
        from importlib.metadata import version
        return version(pkg)
    except Exception:
        return None


def build_requirements(versions, pruned):
    needs_torch = any(s["type"] == "torch" for s in pruned.values())
    lines = [f"# Versi library = lingkungan yang melatih artefak (artifacts/versions.json, dilatih {versions.get('trained_at', '?')}).",
             f"# Python saat training: {versions.get('python', '?')}. Pakai Python minor yang sama. TensorFlow TIDAK dipakai.",
             "# Model scikit-learn (.joblib) sensitif terhadap versi: jangan ganti versi tanpa melatih ulang.",
             "# Daftar lengkap seluruh paket saat training: artifacts/requirements-lock.txt (acuan, tidak perlu dipasang semua).",
             ""]
    for pkg in ["numpy", "scikit-learn", "joblib", "emoji", "imbalanced-learn"]:
        v = versions.get(pkg)
        if v:
            note = "   # perlu untuk membuka pipeline imblearn" if pkg == "imbalanced-learn" else ""
            lines.append(f"{pkg}=={v}{note}")
    if needs_torch and versions.get("torch"):
        lines += ["", "# PyTorch (BiLSTM). Versi CPU cukup:",
                  f"#   pip install torch=={versions['torch']} --index-url https://download.pytorch.org/whl/cpu",
                  f"torch=={versions['torch']}"]
    lines += ["", "# REST API (main.py). Versi paket ini tidak dicatat di versions.json; ini versi yang diuji bersama kode."]
    for pkg, tested in WEB_TESTED.items():
        lines.append(f"{pkg}=={installed(pkg) or tested}")
    (SERVICE / "requirements.txt").write_text("\n".join(lines) + "\n", encoding="utf-8")

    dev = ["# Untuk menjalankan ulang notebook AS0-AS2 (bukan untuk deployment).",
           "# Versi di bawah dicatat saat training; paket tanpa versi mengikuti lingkungan Colab (tidak dicatat).",
           f"numpy=={versions.get('numpy', '')}".rstrip("="), f"pandas=={versions.get('pandas', '')}".rstrip("="),
           f"scikit-learn=={versions.get('scikit-learn', '')}".rstrip("="),
           f"imbalanced-learn=={versions.get('imbalanced-learn', '')}".rstrip("="),
           f"torch=={versions.get('torch', '')}".rstrip("="), f"emoji=={versions.get('emoji', '')}".rstrip("="),
           f"joblib=={versions.get('joblib', '')}".rstrip("="), "scipy", "matplotlib", "seaborn", "wordcloud", "jupyter"]
    (EXPER / "requirements-dev.txt").write_text("\n".join(dev) + "\n", encoding="utf-8")
    print("[2] requirements.txt ditulis dari versions.json")


# ----------------------------------------------------------------------------- 3. experiments
def build_experiments(project):
    EXPER.mkdir(parents=True, exist_ok=True)
    for nb in NOTEBOOKS:
        if (project / nb).exists():
            copy(project / nb, EXPER / nb)
        else:
            print(f"    peringatan: {nb} tidak ada di {project}")
    if (project / "sentiment_model.py").exists():
        copy(project / "sentiment_model.py", EXPER / "sentiment_model.py")
    rep = EXPER / "reports"
    if rep.exists():
        shutil.rmtree(rep)
    keep = [("reports/as1", ["summary.txt", "experiment_log.csv", "speed_size.csv", "val_metrics_best_per_model.csv"]),
            ("reports/as2", ["summary.txt", "all_candidates_validation.csv", "external_fuzta_metrics.csv", "significance_test.csv",
                             "test_confusion_matrix_final.csv", "test_metrics_all.csv", "test_per_class.csv"]),
            ("data/processed", ["data_info.json"])]
    n = 0
    for d, names in keep:
        for name in names:
            s = project / d / name
            if s.exists():
                copy(s, rep / Path(d).name / name); n += 1
    figs = project / "reports" / "figures"
    if figs.exists():
        for p in figs.glob("*.png"):
            copy(p, rep / "figures" / p.name); n += 1
    print(f"[3] experiments: {len(NOTEBOOKS)} notebook + {n} file laporan (tanpa dataset, tanpa test_predictions_final.csv)")


# ----------------------------------------------------------------------------- 4. model card
def pct(x):
    return f"{x:.4f}".replace(".", ",")


def build_model_card(cfg, pruned, versions):
    m = cfg.get("metrics", {})
    rows = []
    for key, title in [("validation", "Validation (dipakai memilih model)"), ("test", "Test (evaluasi akhir)"),
                       ("external_pizza_fuzta", "Eksternal: ulasan asli Pizza Fuzta (tidak dipakai training/seleksi)")]:
        d = m.get(key)
        if d:
            rows.append(f"| {title} | {pct(d['accuracy'])} | {pct(d['macro_f1'])} | {pct(d['macro_precision'])} | {pct(d['macro_recall'])} |"
                        f" {pct(d['f1_Negative'])} / {pct(d['f1_Neutral'])} / {pct(d['f1_Positive'])} |")
    mem = "\n".join(f"| `{k}` | {v['display_name']} | {v.get('strategy', '-')} | {pct(v['val_macro_f1'])} | {v['type']} |" for k, v in pruned.items())
    text = f"""# Model Card: Sentiment Analysis Pizza Fuzta

Dibuat otomatis dari `artifacts/ensemble_config.json` pada {datetime.now().strftime('%Y-%m-%d %H:%M')}. Jangan diedit manual.

## Model final
- **Versi model:** `{cfg['model_version']}` (dibekukan {cfg.get('frozen_at', '?')})
- **Konfigurasi:** `{cfg.get('candidate_name', '')}`, metode **{cfg['method']} voting**{'' if not cfg.get('weights') else ', berbobot ' + str(cfg['weights'])}
- **Dipilih berdasarkan:** {cfg.get('selected_by', '')}
- **Tanpa Transformer.** Model yang tidak terpilih tidak disertakan di paket deployment.
- **Kelas keluaran:** `negative`, `neutral`, `positive` (urutan tetap, `label_id` 0/1/2)

| Anggota | Model | Strategi imbalance | Val Macro-F1 (tunggal) | Tipe |
|---|---|---|---|---|
{mem}

## Hasil evaluasi
| Set | Accuracy | Macro-F1 | Macro-Precision | Macro-Recall | F1 Neg / Neu / Pos |
|---|---|---|---|---|---|
{chr(10).join(rows)}

Kecepatan inferensi (batch, CPU): {m.get('latency_ms_per_review_batch_cpu', '?')} ms/ulasan. Prediksi satu teks per request lebih lambat dari batch.

## Lingkungan training
Python {versions.get('python')}, numpy {versions.get('numpy')}, scikit-learn {versions.get('scikit-learn')}, torch {versions.get('torch')}, emoji {versions.get('emoji')}, joblib {versions.get('joblib')}, imbalanced-learn {versions.get('imbalanced-learn')}. Data namespace `{versions.get('data_namespace')}`.

## Batasan yang perlu diketahui
- Hasil eksternal Pizza Fuzta berasal dari ulasan dalam jumlah kecil dengan kelas negatif sangat sedikit, sehingga angka per kelas mudah bergeser.
- Pada test, ensemble ini tidak terbukti berbeda bermakna dari model tunggal terbaik atau hard voting; lihat `experiments/reports/as2/significance_test.csv`.
- Ulasan bernada informasi netral tanpa opini cenderung diprediksi positif. Ulasan dengan negasi atau kata kontras lebih sering salah.
- Teks sangat pendek, bahasa campuran, atau di luar topik makanan dapat menghasilkan keyakinan yang tidak mencerminkan makna sebenarnya. Gunakan `confidence` sebagai petunjuk, bukan jaminan.
"""
    (SERVICE / "MODEL_CARD.md").write_text(text, encoding="utf-8")
    print("[4] MODEL_CARD.md ditulis dari ensemble_config.json")


# ----------------------------------------------------------------------------- 5. verifikasi kesamaan
def load_module(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    mod = importlib.util.module_from_spec(spec)
    sys.modules[name] = mod
    spec.loader.exec_module(mod)
    return mod


def verify(project, check_saved_pred):
    import numpy as np
    import pandas as pd
    sys.path.insert(0, str(SERVICE))
    exp = load_module("sentiment_model_exp", project / "sentiment_model.py")
    dep_pre = load_module("preprocessing", SERVICE / "preprocessing.py")  # model.py meng-import modul bernama ini
    dep = load_module("model_dep", SERVICE / "model.py")

    ref = exp.SentimentModel(project / "artifacts")
    new = dep.SentimentModel(SERVICE / "artifacts")
    assert ref.member_names == new.member_names, "anggota ensemble berbeda"

    texts = ["Pizzanya enak banget, kejunya melimpah!!", "Pengiriman lama dan pizzanya sudah dingin.",
             "Harga standar, rasanya biasa saja.", "gak enak, nggak bakal beli lagi 😡😡", "Pesan 2 large pepperoni via GoFood."]
    pred_csv = project / "reports" / "as2" / "test_predictions_final.csv"
    saved = None
    if pred_csv.exists():
        saved = pd.read_csv(pred_csv, keep_default_na=False)
        texts = texts + saved["text"].tolist()
    a = ref.predict_batch(texts)
    b = new.predict_batch(texts)
    bad = [i for i, (x, y) in enumerate(zip(a, b))
           if x.get("clean_text") != y.get("clean_text") or x.get("sentiment") != y.get("sentiment")
           or abs(x.get("confidence", 0) - y.get("confidence", 0)) > 1e-6]
    if bad:
        die(f"Kode deployment berbeda dari kode eksperimen pada {len(bad)}/{len(texts)} teks (contoh indeks {bad[:5]}).")
    print(f"[5a] deployment == eksperimen: {len(texts)} teks, clean_text + label + confidence identik")

    ones = [new.predict_batch([t])[0] for t in texts[:150]]
    flip = [i for i, (x, y) in enumerate(zip(ones, b[:150])) if x.get("sentiment") != y.get("sentiment")]
    if flip:
        die(f"Prediksi 1 teks berbeda dari prediksi batch pada indeks {flip[:5]}.")
    print("[5b] prediksi 1 teks == prediksi batch (150 teks)")

    if saved is not None:
        names = [x.get("sentiment") for x in b[5:]]
        pred_col = saved["pred"].tolist()
        label_of = {0: "negative", 1: "neutral", 2: "positive"}
        want = [label_of[int(p)] if str(p).strip().lstrip("-").isdigit() else str(p).strip().lower() for p in pred_col]
        agree = float(np.mean([n == w for n, w in zip(names, want)]))
        print(f"[5c] cocok dengan prediksi tersimpan AS2 (test_predictions_final.csv): {agree:.4%}")
        if check_saved_pred and agree < 1.0:
            die("Prediksi paket deployment tidak sama dengan prediksi final AS2. Jangan serahkan paket ini.")


# ----------------------------------------------------------------------------- 6. pemindaian keamanan
def scan():
    problems = []
    for p in REPO.rglob("*"):
        if not p.is_file() or ".git" in p.parts:
            continue
        if p.name in FORBIDDEN_NAMES:
            problems.append(f"file terlarang: {p.relative_to(REPO)}")
        if p.suffix in {".py", ".txt", ".md", ".json", ".ipynb", ".yml", ".yaml", ".env", ".cfg", ".toml"} and p.stat().st_size < 5_000_000:
            try:
                t = p.read_text(encoding="utf-8", errors="ignore")
            except Exception:
                continue
            for label, rx in SECRET_PATTERNS.items():
                if p.name == "build_handover.py":
                    continue
                if rx.search(t):
                    problems.append(f"{label} terdeteksi di {p.relative_to(REPO)}")
    if problems:
        die("Pemindaian keamanan menemukan:\n  - " + "\n  - ".join(problems))
    print("[6] pemindaian: tidak ada Pizza_Fuzta.csv, .env, token, atau kunci di dalam repo")


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--project", required=True, type=Path, help="folder proyek hasil run AS0-AS2 (berisi artifacts/ dan reports/)")
    ap.add_argument("--verify", action="store_true", help="buktikan deployment == eksperimen (butuh torch, sklearn, emoji terpasang)")
    ap.add_argument("--no-saved-pred", action="store_true", help="lewati syarat cocok dengan test_predictions_final.csv (hanya untuk uji)")
    a = ap.parse_args()
    project = a.project.resolve()
    cfg, pruned, versions = build_artifacts(project)
    build_requirements(versions, pruned)
    build_experiments(project)
    build_model_card(cfg, pruned, versions)
    if a.verify:
        verify(project, check_saved_pred=not a.no_saved_pred)
    scan()
    print("\nSELESAI. Lanjutkan dengan HANDOVER_CHECKLIST.md")


if __name__ == "__main__":
    main()
