
"""
Pizza Fuzta Chatbot API
Integrasi Laravel dan Telegram.
Mendukung role: admin, cashier, customer.
"""

import os
import hmac
import logging
import threading
from datetime import date

from pathlib import Path
from typing import Annotated, Literal

from dotenv import load_dotenv
from fastapi import FastAPI, Header, HTTPException, Depends
from pydantic import BaseModel, Field

# ============================================================
# 1. LOAD ENVIRONMENT
# ============================================================

BASE_DIR = Path(__file__).resolve().parent.parent

load_dotenv(BASE_DIR / ".env")

from src.chatbot import chat


# ============================================================
# 2. CONFIGURATION
# ============================================================

logging.basicConfig(level=logging.INFO)

logger = logging.getLogger("pizza_fuzta.api")

API_KEY = os.getenv("CHATBOT_API_KEY", "").strip()

OWNER_KEY = os.getenv("CHATBOT_OWNER_KEY", "").strip()
TELEGRAM_KEY = os.getenv("CHATBOT_TELEGRAM_KEY", "").strip()
configured = [key for key in (API_KEY, OWNER_KEY, TELEGRAM_KEY) if key]
if any(len(key) < 32 for key in configured) or len(set(configured)) != len(configured):
    raise RuntimeError("Gunakan kunci berbeda dengan panjang minimal 32 karakter.")

ADMIN_IDS = {
    item.strip()
    for item in os.getenv("ADMIN_TELEGRAM_IDS", "").split(",")
    if item.strip()
}

CASHIER_IDS = {
    item.strip()
    for item in os.getenv("CASHIER_TELEGRAM_IDS", "").split(",")
    if item.strip()
}

MAX_MESSAGE_CHARS = int(
    os.getenv("CHATBOT_MAX_MESSAGE_CHARS", "2000")
)

MAX_HISTORY_ITEMS = int(
    os.getenv("CHATBOT_MAX_HISTORY_ITEMS", "20")
)

if len(API_KEY) < 32:
    raise RuntimeError(
        "CHATBOT_API_KEY belum diisi atau kurang dari 32 karakter."
    )


# ============================================================
# 3. FASTAPI
# ============================================================

app = FastAPI(
    title="Pizza Fuzta Chatbot API",
    description="Chatbot API untuk Laravel dan Telegram",
    version="1.0.0"
)


# ============================================================
# 4. CHATBOT LOCK
# ============================================================

chat_lock = threading.Lock()


# ============================================================
# 5. TELEGRAM CONVERSATION STORAGE
# ============================================================

telegram_histories = {}


# ============================================================
# 6. REQUEST SCHEMAS
# ============================================================

class HistoryItem(BaseModel):

    role: Literal["user", "assistant"]

    content: str


class ChatRequest(BaseModel, extra="forbid", str_strip_whitespace=True):

    message: str = Field(
        ...,
        min_length=1,
        max_length=MAX_MESSAGE_CHARS
    )

    history: list[HistoryItem] = Field(
        default_factory=list,
        max_length=MAX_HISTORY_ITEMS
    )


class TelegramChatRequest(BaseModel):

    telegram_user_id: str

    message: str = Field(
        ...,
        min_length=1,
        max_length=MAX_MESSAGE_CHARS
    )


# ============================================================
# 7. AUTHENTICATION
# ============================================================

def chat_role(x_api_key: str = Header(default="")):
    if OWNER_KEY and hmac.compare_digest(x_api_key.encode(), OWNER_KEY.encode()):
        return "admin"
    if hmac.compare_digest(x_api_key.encode(), API_KEY.encode()):
        return "customer"
    raise HTTPException(401, "API key tidak valid.")


def verify_telegram(x_api_key: str = Header(default="")):
    if not TELEGRAM_KEY or not hmac.compare_digest(x_api_key.encode(), TELEGRAM_KEY.encode()):
        raise HTTPException(401, "API key tidak valid.")


# ============================================================
# 8. ROLE MANAGEMENT
# ============================================================

def get_user_role(telegram_user_id: str):

    telegram_user_id = str(telegram_user_id).strip()

    if telegram_user_id in ADMIN_IDS:
        return "admin"

    if telegram_user_id in CASHIER_IDS:
        return "cashier"

    return "customer"


# ============================================================
# 9. HISTORY HELPER
# ============================================================

def clean_history(history):

    cleaned = []

    for item in history:

        if isinstance(item, dict):
            role = item.get("role")
            content = item.get("content")
        else:
            role = item.role
            content = item.content

        if role in ("user", "assistant"):

            cleaned.append({
                "role": role,
                "content": str(content)[:4000]
            })

    return cleaned[-MAX_HISTORY_ITEMS:]


# ============================================================
# 10. HEALTH CHECK
# ============================================================

@app.get("/health")
def health():

    return {
        "success": True,
        "status": "healthy",
        "application": "Pizza Fuzta Chatbot API"
    }


# ============================================================
# 11. LARAVEL CHAT ENDPOINT
# ============================================================

class ForecastRequest(BaseModel, extra="forbid"):
    outlet: Literal["Pizza Fuzta Karah", "Pizza Fuzta Medokan"]
    through: date
    sales: list[Annotated[int, Field(strict=True, ge=0)]] = Field(min_length=30, max_length=30)


@app.post("/forecast")
def forecast(payload: ForecastRequest, role: str = Depends(chat_role)):
    if role != "admin":
        raise HTTPException(403, "Khusus pemilik.")
    import pandas as pd
    from src.forecasting import forecast_omzet

    history = pd.DataFrame({
        "tanggal": pd.date_range(end=payload.through, periods=30),
        "outlet": payload.outlet,
        "total_sales": payload.sales,
    })
    with chat_lock:
        result, _ = forecast_omzet(history, outlet=payload.outlet, end_date=payload.through)
    return {"days": [
        {"date": row.tanggal.date(), "idr": round(row.forecast_total_sales)}
        for row in result.itertuples()
    ]}


@app.post("/chat")
def laravel_chat(payload: ChatRequest, role: str = Depends(chat_role)):
    message = payload.message.strip()

    history = clean_history(payload.history)

    try:

        with chat_lock:

            result = chat(
                user_message=message,
                history=history,
                user_role=role
            )

        return {
            "success": bool(result.get("success")),
            "response": str(result.get("response", "")),
            "history": clean_history(
                result.get("history", history)
            )
        }

    except Exception:

        logger.exception("Laravel chatbot error.")

        raise HTTPException(
            status_code=500,
            detail="Gagal memproses pertanyaan."
        )


# ============================================================
# 12. TELEGRAM PROFILE
# ============================================================

@app.get(
    "/telegram/profile/{telegram_user_id}",
    dependencies=[Depends(verify_telegram)]
)
def telegram_profile(telegram_user_id: str):

    if not telegram_user_id.isdigit():

        raise HTTPException(
            status_code=400,
            detail="Telegram User ID tidak valid."
        )

    return {
        "telegram_user_id": telegram_user_id,
        "role": get_user_role(telegram_user_id)
    }


# ============================================================
# 13. TELEGRAM CHAT
# ============================================================

@app.post(
    "/telegram/chat",
    dependencies=[Depends(verify_telegram)]
)
def telegram_chat(payload: TelegramChatRequest):

    telegram_user_id = payload.telegram_user_id.strip()

    if not telegram_user_id.isdigit():

        raise HTTPException(
            status_code=400,
            detail="Telegram User ID tidak valid."
        )

    message = payload.message.strip()

    role = get_user_role(telegram_user_id)

    try:

        with chat_lock:

            history = telegram_histories.get(
                telegram_user_id,
                []
            )

            result = chat(
                user_message=message,
                history=history,
                # Telegram has no verified branch membership for cashier tools.
                user_role="admin" if role == "admin" else "customer"
            )

            new_history = clean_history(
                result.get("history", history)
            )

            telegram_histories[telegram_user_id] = new_history

        return {
            "success": bool(result.get("success")),
            "response": str(result.get("response", "")),
            "role": role,
            "history": new_history
        }

    except Exception:

        logger.exception("Telegram chatbot error.")

        raise HTTPException(
            status_code=500,
            detail="Gagal memproses pertanyaan Telegram."
        )


# ============================================================
# 14. RESET TELEGRAM HISTORY
# ============================================================

@app.delete(
    "/telegram/history/{telegram_user_id}",
    dependencies=[Depends(verify_telegram)]
)
def reset_telegram_history(telegram_user_id: str):

    if not telegram_user_id.isdigit():

        raise HTTPException(
            status_code=400,
            detail="Telegram User ID tidak valid."
        )

    with chat_lock:

        telegram_histories.pop(
            telegram_user_id,
            None
        )

    return {
        "success": True,
        "message": "Riwayat percakapan berhasil dihapus."
    }
