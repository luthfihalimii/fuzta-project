# ==========================================
# 1. IMPORT LIBRARIES
# ==========================================

import os
import pandas as pd
import numpy as np

from pathlib import Path
from dotenv import load_dotenv

from sqlalchemy import create_engine, text
from IPython.display import display, Markdown

print("Libraries berhasil di-import!")


import logging

from src.chatbot import chat


# ============================================================
# 1. CONFIGURATION
# ============================================================

CHATBOT_NAME = "PIZZA FUZTA AI ASSISTANT"

SUGGESTED_QUESTIONS = [
    "Berapa pendapatan Pizza Fuzta hari ini?",
    "Berapa omzet Pizza Fuzta bulan ini?",
    "Outlet mana yang memiliki penjualan tertinggi?",
    "Bahan baku apa yang stoknya paling sedikit?",
    "Bahan baku apa yang sudah habis?",
    "Bagaimana kondisi stok bahan baku outlet Karah?",
    "Apa produk yang paling banyak terjual?",
    "Apa produk yang paling jarang dibeli?",
    "Bandingkan prediksi omzet kedua outlet untuk 7 hari ke depan",
    "Berapa prediksi omzet kedua outlet untuk 7 hari ke depan?",
    "Tunjukkan dashboard penjualan"
]


# ============================================================
# 2. DISPLAY HEADER
# ============================================================

def display_header():

    print("\n" + "=" * 65)
    print(f"       {CHATBOT_NAME}")
    print("=" * 65)

    print("\nSelamat datang di Pizza Fuzta AI Assistant!")
    print("Silakan tanyakan informasi atau analisis terkait Pizza Fuzta.")

    print("\n" + "-" * 65)
    print("CONTOH PERTANYAAN YANG BISA KAMU AJUKAN")
    print("-" * 65)

    for i, question in enumerate(SUGGESTED_QUESTIONS, start=1):
        print(f"{i}. {question}")

    print("\n" + "-" * 65)
    print("Ketik pertanyaanmu pada kolom di bawah.")
    print("Ketik 'exit' atau 'keluar' untuk mengakhiri chatbot.")
    print("=" * 65)


# ============================================================
# 3. DISPLAY AI RESPONSE
# ============================================================

def display_response(response):

    print("\n" + "=" * 65)
    print("PIZZA FUZTA AI")
    print("=" * 65)

    print(response)

    print("\n" + "=" * 65)


# ============================================================
# 4. MAIN APPLICATION
# ============================================================

def main():

    # Menyimpan percakapan selama aplikasi berjalan
    history = []

    display_header()

    while True:

        try:

            user_message = input("\nKamu: ").strip()

            # ------------------------------------------------
            # A. EMPTY INPUT
            # ------------------------------------------------

            if not user_message:
                print("Silakan masukkan pertanyaan terlebih dahulu.")
                continue

            # ------------------------------------------------
            # B. EXIT APPLICATION
            # ------------------------------------------------

            if user_message.lower() in [
                "exit",
                "keluar",
                "quit"
            ]:

                print("\nTerima kasih telah menggunakan Pizza Fuzta AI!")
                break

            # ------------------------------------------------
            # C. PROCESS QUESTION WITH AI
            # ------------------------------------------------

            print("\nPizza Fuzta AI sedang menganalisis pertanyaan...")

            result = chat(
                user_message=user_message,
                history=history
            )

            # Update conversation history
            history = result["history"]

            # ------------------------------------------------
            # D. DISPLAY RESPONSE
            # ------------------------------------------------

            display_response(result["response"])

        except KeyboardInterrupt:

            print("\n\nChatbot dihentikan oleh pengguna.")
            break

        except Exception as e:

            logging.exception("Terjadi kesalahan pada aplikasi.")

            print("\nMaaf, terjadi kesalahan pada sistem.")
            print("Silakan coba kembali.")


# ============================================================
# 5. RUN APPLICATION
# ============================================================

if __name__ == "__main__":
    main()
