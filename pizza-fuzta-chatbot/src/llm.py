
import os
import logging
from pathlib import Path

import requests
from dotenv import load_dotenv
from google import genai
from google.genai import types
from groq import Groq


# ============================================================
# 1. CONFIGURATION
# ============================================================

BASE_DIR = Path(__file__).resolve().parent.parent

load_dotenv(BASE_DIR / ".env", override=True)

GEMINI_API_KEY = os.getenv("GEMINI_API_KEY")
GROQ_API_KEY = os.getenv("GROQ_API_KEY")
OPENROUTER_API_KEY = os.getenv("OPENROUTER_API_KEY")

GEMINI_MODEL = os.getenv(
    "GEMINI_MODEL",
    "gemini-3.8-flash"
)

GROQ_MODEL = os.getenv(
    "GROQ_MODEL",
    "qwen/qwen3.8-27b"
)

OPENROUTER_MODEL = os.getenv(
    "OPENROUTER_MODEL",
    "nvidia/nemotron-3.5-lightning:free"
)

ENABLE_GROQ = (
    os.getenv("ENABLE_GROQ", "true").lower() == "true"
)

ENABLE_OPENROUTER = (
    os.getenv("ENABLE_OPENROUTER", "true").lower() == "true"
)

OPENROUTER_URL = "https://openrouter.ai/api/v1/chat/completions"


# ============================================================
# 2. LOGGING
# ============================================================

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s | %(levelname)s | %(message)s"
)

logger = logging.getLogger(__name__)


# ============================================================
# 3. INITIALIZE CLIENTS
# ============================================================

gemini_client = (
    genai.Client(api_key=GEMINI_API_KEY)
    if GEMINI_API_KEY else None
)

groq_client = (
    Groq(api_key=GROQ_API_KEY)
    if GROQ_API_KEY and ENABLE_GROQ else None
)


# ============================================================
# 4. PREPARE MESSAGES
# ============================================================

def prepare_messages(messages, system_instruction=None):
    """
    Mengubah input menjadi format messages OpenAI-compatible.

    Input dapat berupa:
    - String
    - List of dictionaries dengan role dan content
    """

    if isinstance(messages, str):
        messages = [
            {
                "role": "user",
                "content": messages
            }
        ]

    if not isinstance(messages, list) or not messages:
        raise ValueError("Messages harus berupa string atau list.")

    normalized = []

    for message in messages:
        role = message.get("role")
        content = message.get("content")

        if role not in ["system", "user", "assistant"]:
            raise ValueError(f"Role tidak valid: {role}")

        if not isinstance(content, str) or not content.strip():
            raise ValueError("Message content harus berupa teks.")

        normalized.append({
            "role": role,
            "content": content
        })

    if system_instruction:
        normalized.insert(
            0,
            {
                "role": "system",
                "content": system_instruction
            }
        )

    return normalized


# ============================================================
# 5. GEMINI PROVIDER
# ============================================================

def generate_gemini(messages, temperature, max_tokens):
    if not gemini_client:
        raise RuntimeError("Gemini API key belum tersedia.")

    system_instruction = "\n".join(
        message["content"]
        for message in messages
        if message["role"] == "system"
    )

    conversation = []

    for message in messages:
        if message["role"] == "system":
            continue

        role = (
            "Pengguna"
            if message["role"] == "user"
            else "Asisten"
        )

        conversation.append(
            f"{role}: {message['content']}"
        )

    prompt = "\n\n".join(conversation)

    response = gemini_client.models.generate_content(
        model=GEMINI_MODEL,
        contents=prompt,
        config=types.GenerateContentConfig(
            system_instruction=system_instruction or None,
            temperature=temperature,
            max_output_tokens=max_tokens
        )
    )

    answer = response.text
    if response.candidates:
        candidate = response.candidates[0]

        logger.info(
            "Gemini finish reason: %s",
            candidate.finish_reason
        )

        logger.info(
            "Gemini usage metadata: %s",
            response.usage_metadata
        )

    if not answer or not answer.strip():
        raise RuntimeError("Gemini menghasilkan jawaban kosong.")

    return answer.strip()


# ============================================================
# 6. GROQ PROVIDER
# ============================================================

def generate_groq(messages, temperature, max_tokens):
    if not groq_client:
        raise RuntimeError("Groq API tidak aktif atau API key kosong.")

    response = groq_client.chat.completions.create(
        model=GROQ_MODEL,
        messages=messages,
        temperature=temperature,
        max_tokens=max_tokens
    )

    answer = response.choices[0].message.content

    if not answer or not answer.strip():
        raise RuntimeError("Groq menghasilkan jawaban kosong.")

    return answer.strip()


# ============================================================
# 7. OPENROUTER PROVIDER
# ============================================================

def generate_openrouter(messages, temperature, max_tokens):
    if not OPENROUTER_API_KEY or not ENABLE_OPENROUTER:
        raise RuntimeError(
            "OpenRouter tidak aktif atau API key kosong."
        )

    headers = {
        "Authorization": f"Bearer {OPENROUTER_API_KEY}",
        "Content-Type": "application/json"
    }

    payload = {
        "model": OPENROUTER_MODEL,
        "messages": messages,
        "temperature": temperature,
        "max_tokens": max_tokens,
        "reasoning": {
            "effort": "low"
        }
    }

    response = requests.post(
        OPENROUTER_URL,
        headers=headers,
        json=payload,
        timeout=90
    )

    response.raise_for_status()

    result = response.json()

    choices = result.get("choices", [])

    if not choices:
        raise RuntimeError("OpenRouter tidak mengembalikan choices.")

    message = choices[0].get("message", {})
    answer = message.get("content")

    if not answer or not isinstance(answer, str) or not answer.strip():
        raise RuntimeError(
            "OpenRouter menghasilkan jawaban kosong. "
            f"Finish reason: {choices[0].get('finish_reason')}"
        )

    return answer.strip()


# ============================================================
# 8. MAIN LLM FUNCTION WITH AUTOMATIC FAILOVER
# ============================================================

def generate_response(
    messages,
    system_instruction=None,
    temperature=0.3,
    max_tokens=1000
):
    """
    Generate jawaban menggunakan urutan:

    1. Gemini
    2. Groq
    3. OpenRouter

    Jika satu provider gagal, sistem mencoba provider berikutnya.

    Return:
    {
        "success": True,
        "provider": "...",
        "model": "...",
        "response": "..."
    }
    """

    prepared_messages = prepare_messages(
        messages,
        system_instruction
    )

    providers = [
        {
            "name": "Gemini",
            "model": GEMINI_MODEL,
            "enabled": bool(GEMINI_API_KEY),
            "function": generate_gemini
        },
        {
            "name": "Groq",
            "model": GROQ_MODEL,
            "enabled": bool(groq_client),
            "function": generate_groq
        },
        {
            "name": "OpenRouter",
            "model": OPENROUTER_MODEL,
            "enabled": (
                bool(OPENROUTER_API_KEY)
                and ENABLE_OPENROUTER
            ),
            "function": generate_openrouter
        }
    ]

    errors = []

    for provider in providers:

        if not provider["enabled"]:
            logger.warning(
                "%s dilewati: provider tidak aktif.",
                provider["name"]
            )
            continue

        logger.info(
            "Mencoba provider: %s | Model: %s",
            provider["name"],
            provider["model"]
        )

        try:
            answer = provider["function"](
                messages=prepared_messages,
                temperature=temperature,
                max_tokens=max_tokens
            )

            logger.info(
                "Berhasil menggunakan provider: %s",
                provider["name"]
            )

            return {
                "success": True,
                "provider": provider["name"],
                "model": provider["model"],
                "response": answer
            }

        except Exception as e:

            error_message = str(e)

            logger.error(
                "%s gagal: %s",
                provider["name"],
                error_message
            )

            errors.append({
                "provider": provider["name"],
                "error": error_message
            })

            logger.warning(
                "Beralih ke provider berikutnya."
            )

    # Semua provider gagal

    logger.error("Seluruh provider AI tidak tersedia.")

    raise RuntimeError(
        "Maaf, seluruh layanan AI sedang tidak tersedia. "
        "Silakan coba kembali beberapa saat lagi."
    ) from None
