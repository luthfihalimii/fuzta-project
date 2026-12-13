"""
main.py: layanan REST (FastAPI) untuk Sentiment Analysis ulasan Pizza Fuzta.

Jalankan dari folder ini:
    uvicorn main:app --host 0.0.0.0 --port 8001

Nama endpoint di bawah adalah USULAN. Sesuaikan dengan kontrak API yang disepakati tim AE/FS (Kikin)
sebelum dipakai di produksi. Model dimuat sekali saat server start; tidak ada training saat deployment.
"""
from contextlib import asynccontextmanager
from typing import List

from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, Field

import model as sm


@asynccontextmanager
async def lifespan(app: FastAPI):
    sm.get_model()          # muat artefak sekali saat server start (bukan pada request pertama)
    yield


app = FastAPI(title="Pizza Fuzta Sentiment API", version="1.0.0", lifespan=lifespan)


class PredictRequest(BaseModel):
    text: str = Field(..., description="Teks ulasan pelanggan", examples=["Pizzanya enak, kejunya melimpah!"])


class BatchRequest(BaseModel):
    texts: List[str] = Field(..., min_length=1, max_length=1000, description="Maksimal 1000 ulasan per request")


@app.get("/sentiment/health")
def health():
    info = sm.get_model().info()
    return {"status": "ok", "model_version": info["model_version"], "method": info["method"],
            "members": info["members"], "labels": info["labels"]}


@app.post("/sentiment/predict")
def predict(req: PredictRequest):
    try:
        return sm.predict_sentiment(req.text)
    except sm.InvalidTextError as e:
        raise HTTPException(status_code=422, detail=str(e))


@app.post("/sentiment/predict-batch")
def predict_batch(req: BatchRequest):
    results = sm.predict_batch(req.texts)          # teks tidak valid -> item berisi "error", batch tetap jalan
    return {"count": len(results), "results": results}
