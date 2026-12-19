"""
Uji cepat layanan tanpa menjalankan server (memakai TestClient FastAPI).
Jalankan dari folder deployment/sentiment_service:   python tests/test_service.py
Berhenti dengan pesan jelas bila ada yang gagal. Tidak memerlukan koneksi internet.
"""
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from fastapi.testclient import TestClient  # noqa: E402

import main  # noqa: E402

REQ = json.loads((ROOT / "tests" / "sample_requests.json").read_text(encoding="utf-8"))
LABELS = {"negative": 0, "neutral": 1, "positive": 2}


def check(cond, msg):
    if not cond:
        print(f"[GAGAL] {msg}")
        sys.exit(1)
    print(f"[ok] {msg}")


with TestClient(main.app) as c:
    h = c.get("/sentiment/health")
    check(h.status_code == 200 and h.json()["status"] == "ok", f"GET /sentiment/health -> 200, versi model {h.json().get('model_version')}")

    for t in REQ["valid"]:
        r = c.post("/sentiment/predict", json={"text": t})
        j = r.json()
        check(r.status_code == 200 and j["sentiment"] in LABELS and j["label_id"] == LABELS[j["sentiment"]]
              and abs(sum(j["probabilities"].values()) - 1) < 1e-2 and 0 <= j["confidence"] <= 1,
              f"POST /sentiment/predict -> {j['sentiment']} ({j['confidence']}) untuk: {t[:40]}")

    for t in REQ["invalid"]:
        r = c.post("/sentiment/predict", json={"text": t})
        check(r.status_code == 422, f"teks tidak valid {t!r} -> 422")

    b = c.post("/sentiment/predict-batch", json={"texts": REQ["valid"] + REQ["invalid"]})
    j = b.json()
    n_ok = sum("error" not in x for x in j["results"])
    check(b.status_code == 200 and j["count"] == len(REQ["valid"]) + len(REQ["invalid"]) and n_ok == len(REQ["valid"]),
          f"POST /sentiment/predict-batch -> {n_ok} berhasil, {j['count'] - n_ok} item berisi 'error', batch tidak gagal total")

    single = [c.post("/sentiment/predict", json={"text": t}).json()["sentiment"] for t in REQ["valid"]]
    batch = [x["sentiment"] for x in j["results"] if "error" not in x]
    check(single == batch, "hasil 1 teks sama dengan hasil batch")

    check(c.post("/sentiment/predict-batch", json={"texts": []}).status_code == 422, "batch kosong -> 422")
print("\nSemua uji lolos.")
