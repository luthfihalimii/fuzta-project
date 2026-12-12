
"""
Chatbot Pizza Fuzta
LLM-driven RAG + Tool Calling
"""

import json
import logging

from src.llm import generate_response


# ============================================================
# 1. CONFIGURATION
# ============================================================

CHATBOT_NAME = "Pizza Fuzta Assistant"

MAX_TOOL_CALLS = 5

DEFAULT_FORECAST_DAYS = 7

MAX_FORECAST_DAYS = 30


# ============================================================
# 2. LOGGING
# ============================================================

logger = logging.getLogger(__name__)


# ============================================================
# 3. TOOL REGISTRY
# ============================================================

TOOL_REGISTRY = {

    "sales_today": {
        "description": (
            "Mengambil informasi penjualan Pizza Fuzta hari ini."
        ),
        "parameters": {
            "branch_name": "Nama outlet jika ingin difilter."
        }
    },

    "sales_month": {
        "description": (
            "Mengambil informasi penjualan Pizza Fuzta bulan ini."
        ),
        "parameters": {
            "branch_name": "Nama outlet jika ingin difilter."
        }
    },

    "branch_sales": {
        "description": (
            "Membandingkan penjualan antar-outlet Pizza Fuzta."
        ),
        "parameters": {}
    },

    "sales_latest_date": {
        "description": (
            "Mengambil tanggal dan data penjualan terakhir."
        ),
        "parameters": {}
    },

    "stock_status": {
        "description": (
            "Memeriksa stok bahan baku, termasuk kondisi habis, "
            "menipis, dan aman."
        ),
        "parameters": {
            "branch_name": "Nama outlet.",
            "ingredient_name": "Nama bahan baku."
        }
    },

    "stock_summary": {
        "description": (
            "Menghitung jumlah bahan baku berdasarkan kondisi stok."
        ),
        "parameters": {
            "branch_name": "Nama outlet."
        }
    },

    "top_products": {
        "description": (
            "Mengambil daftar produk yang paling sering dibeli."
        ),
        "parameters": {
            "limit": "Jumlah produk yang ingin ditampilkan."
        }
    },

    "rare_products": {
        "description": (
            "Mengambil daftar produk yang paling jarang dibeli."
        ),
        "parameters": {
            "limit": "Jumlah produk yang ingin ditampilkan."
        }
    },

   
    "forecast": {
        "description": (
            "Memprediksi omzet outlet Pizza Fuzta menggunakan "
            "model BiLSTM dan Random Forest."
        ),
        "parameters": {
            "outlet": "Nama outlet atau None untuk kedua outlet.",
            "n_days": "Jumlah hari yang ingin diprediksi."
        }
    },

    "comment_sentiment_analysis": {
        "description": (
            "Menganalisis sentimen komentar pelanggan Pizza Fuzta "
            "secara keseluruhan atau berdasarkan outlet dan periode. "
            "Mendukung ringkasan jumlah dan persentase sentimen, "
            "perbandingan outlet, tren sentimen, serta daftar komentar."
        ),
        "parameters": {
            "analysis_type": (
                "Jenis analisis: summary, outlet, trend, atau comments."
            ),
            "start_date": "Tanggal awal analisis (YYYY-MM-DD) atau null.",
            "end_date": "Tanggal akhir analisis (YYYY-MM-DD) atau null.",
            "outlet_name": "Nama outlet atau null.",
            "period": "Periode tren: day, week, atau month.",
            "sentiment_label": (
                "Kategori komentar: positive, neutral, atau negative."
            ),
            "limit": "Jumlah komentar yang ingin ditampilkan."
        }
    }
}



# ============================================================
# 4. DISPLAY AVAILABLE TOOLS
# ============================================================

def get_available_tools():

    return [
        {
            "name": name,
            "description": tool["description"],
            "parameters": tool["parameters"]
        }
        for name, tool in TOOL_REGISTRY.items()
    ]



# ============================================================
# 5. LLM TOOL SELECTION
# ============================================================

def understand_question(user_message, history=None):

    available_tools = get_available_tools()

    system_instruction = f"""
Kamu adalah sistem pemahaman pertanyaan untuk
Chatbot {CHATBOT_NAME}.

Tugasmu adalah memahami pertanyaan pengguna dan
menentukan tools yang diperlukan.

TOOLS YANG TERSEDIA:
{json.dumps(available_tools, indent=2, ensure_ascii=False)}


ATURAN:

A. ATURAN UMUM
1. Pahami maksud pertanyaan pengguna.
2. Pilih hanya tools yang relevan dengan pertanyaan.
3. Satu pertanyaan boleh membutuhkan beberapa tools.
4. Jangan memilih tools yang tidak diperlukan.
5. Gunakan hanya nama tools yang tersedia.
6. Jangan mengarang nama tools atau parameter.
7. Jika pertanyaan di luar kemampuan tools,
   supported harus false.
8. Jika pertanyaan membutuhkan data atau kemampuan
   yang tidak tersedia, supported harus false.


B. ATURAN PENJUALAN

1. Pertanyaan tentang penjualan atau pendapatan hari ini
   menggunakan sales_today.

2. Jika pengguna meminta perbandingan penjualan kedua
   outlet HARI INI, cukup gunakan sales_today dengan
   branch_name null. Jangan menggunakan branch_sales.

3. Pertanyaan tentang omzet atau penjualan bulan ini
   menggunakan sales_month.

4. Jika pengguna meminta perbandingan penjualan kedua
   outlet BULAN INI, cukup gunakan sales_month dengan
   branch_name null.

5. Pertanyaan tentang perbandingan atau outlet dengan
   penjualan tertinggi secara keseluruhan atau kumulatif
   menggunakan branch_sales.

6. Pertanyaan tentang tanggal dan data penjualan terakhir
   menggunakan sales_latest_date.

7. Jika outlet tidak disebutkan dan tidak meminta
   perbandingan, gunakan branch_name null.

8. Jika outlet disebutkan, gunakan nama outlet yang valid.

9. Utamakan tool berdasarkan periode waktu yang diminta.
   Jangan menggunakan data kumulatif untuk menjawab
   pertanyaan yang meminta data harian atau bulanan.

C. ATURAN INVENTARIS
1. Pertanyaan tentang kondisi stok, stok habis,
   stok menipis, atau bahan baku tertentu menggunakan
   stock_status.
2. Pertanyaan tentang ringkasan atau jumlah bahan baku
   berdasarkan kondisi stok menggunakan stock_summary.
3. Jika outlet tidak disebutkan, gunakan branch_name null.
4. Jika bahan baku tidak disebutkan, gunakan
   ingredient_name null.
5. Jika outlet disebutkan, gunakan nama outlet yang valid.

D. ATURAN ANALISIS PRODUK
1. Pertanyaan tentang produk terlaris atau paling banyak
   dibeli menggunakan top_products.
2. Pertanyaan tentang produk paling jarang dibeli
   menggunakan rare_products.
3. Jika jumlah produk tidak disebutkan, gunakan limit 10.
4. Jika jumlah produk disebutkan, gunakan limit sesuai
   permintaan dengan rentang 1 sampai 50.

E. ATURAN FORECASTING
1. Pertanyaan tentang prediksi atau perkiraan omzet
   menggunakan forecast.
2. Jika jumlah hari tidak disebutkan, gunakan n_days 7.
3. Jika outlet disebutkan, gunakan nama outlet tersebut.
4. Jika outlet tidak disebutkan dan tidak meminta
   perbandingan, gunakan outlet null.
5. Jika pengguna meminta prediksi kedua outlet,
   WAJIB memilih forecast sebanyak dua kali:
   - Pertama untuk Pizza Fuzta Karah.
   - Kedua untuk Pizza Fuzta Medokan.
6. Jangan menggunakan outlet null untuk permintaan
   perbandingan kedua outlet.
7. Jumlah hari prediksi harus berada dalam rentang 1–30.


F. ATURAN ANALISIS SENTIMEN

1. Pertanyaan tentang ringkasan sentimen pelanggan secara
   keseluruhan menggunakan comment_sentiment_analysis
   dengan analysis_type "summary".

2. Pertanyaan tentang jumlah dan persentase komentar positif,
   netral, dan negatif menggunakan analysis_type "summary".

3. Jika pengguna meminta analisis sentimen berdasarkan outlet,
   gunakan analysis_type "outlet".

4. Jika pengguna meminta tren atau perkembangan sentimen
   berdasarkan waktu, gunakan analysis_type "trend".

5. Untuk tren sentimen:
   - Jika tidak disebutkan, gunakan period "day".
   - Jika pengguna meminta mingguan, gunakan "week".
   - Jika pengguna meminta bulanan, gunakan "month".

6. Jika pengguna meminta contoh atau daftar komentar
   berdasarkan kategori sentimen, gunakan analysis_type
   "comments".

7. Untuk daftar komentar:
   - Jika kategori tidak disebutkan, gunakan sentiment_label null.
   - Jika jumlah tidak disebutkan, gunakan limit 10.
   - Jika jumlah disebutkan, gunakan limit sesuai permintaan
     dengan rentang 1 sampai 100.

8. Jika pengguna meminta analisis sampai hari ini,
   gunakan end_date null agar data sampai tanggal saat query
   dijalankan dapat disertakan.

9. Jika periode tanggal tidak disebutkan, gunakan
   start_date null dan end_date null.

10. Jika outlet tidak disebutkan, gunakan outlet_name null.

11. Jika outlet disebutkan, gunakan nama outlet yang valid.

12. Jangan menggunakan tool analisis produk untuk menjawab
    pertanyaan sentimen pelanggan.

G. NAMA OUTLET VALID
1. Pizza Fuzta Karah
2. Pizza Fuzta Medokan

H. FORMAT KEPUTUSAN
1. Jika pertanyaan didukung, supported harus true.
2. Jika pertanyaan tidak didukung, supported harus false
   dan tools harus berupa list kosong.
3. Setiap tool harus memiliki name dan parameters.
4. Parameters harus mengikuti parameter yang tersedia
   pada TOOLS YANG TERSEDIA.


FORMAT OUTPUT WAJIB JSON:

{{
    "supported": true,
    "tools": [
        {{
            "name": "nama_tool",
            "parameters": {{}}
        }}
    ],
    "reason": "Alasan pemilihan tools"
}}

Jika tidak didukung:

{{
    "supported": false,
    "tools": [],
    "reason": "Alasan tidak dapat menjawab"
}}

Jangan menambahkan markdown atau teks di luar JSON.


"""

    messages = []

    if history:
        messages.extend(history[-6:])

    messages.append({
        "role": "user",
        "content": user_message
    })

    result = generate_response(
        messages=messages,
        system_instruction=system_instruction,
        temperature=0,
        max_tokens=1000
    )

    raw_response = result["response"]

    try:
        decision = json.loads(raw_response)

    except json.JSONDecodeError:

        raise ValueError(
            "LLM menghasilkan format JSON yang tidak valid."
        )

    if not isinstance(decision, dict):
        raise ValueError("Format keputusan LLM tidak valid.")

    if not isinstance(decision.get("supported"), bool):
        raise ValueError("Field supported harus berupa boolean.")

    if not isinstance(decision.get("tools"), list):
        raise ValueError("Field tools harus berupa list.")

    if not isinstance(decision.get("reason"), str):
        raise ValueError("Field reason harus berupa teks.")

    if not decision["supported"] and decision["tools"]:
        raise ValueError("Pertanyaan tidak didukung tetapi tools dipilih.")

    for tool in decision["tools"]:

        if not isinstance(tool, dict):
            raise ValueError("Format tool tidak valid.")

        if tool.get("name") not in TOOL_REGISTRY:
            raise ValueError("LLM memilih tool yang tidak tersedia.")

        if not isinstance(tool.get("parameters"), dict):
            raise ValueError("Parameter tool harus berupa dictionary.")

    return decision


# ============================================================
# 6. TOOL EXECUTOR
# ============================================================

VALID_OUTLETS = [
    "Pizza Fuzta Karah",
    "Pizza Fuzta Medokan"
]


def execute_tool(tool_name, parameters=None):

    if parameters is None:
        parameters = {}

    if tool_name not in TOOL_REGISTRY:
        raise ValueError(f"Tool tidak tersedia: {tool_name}")

    if not isinstance(parameters, dict):
        raise ValueError("Parameter harus berupa dictionary.")

    from src.rag import retrieve_context

    # ========================================================
    # A. SALES
    # ========================================================

    if tool_name in ["sales_today", "sales_month"]:

        branch_name = parameters.get("branch_name")

        if branch_name is not None:
            if not isinstance(branch_name, str):
                raise ValueError("Nama outlet harus berupa teks.")

            if not any(
                outlet.lower() in branch_name.lower()
                or branch_name.lower() in outlet.lower()
                for outlet in VALID_OUTLETS
            ):
                raise ValueError("Nama outlet tidak valid.")

        return retrieve_context(
            intent=tool_name,
            params={"branch_name": branch_name}
        )

    elif tool_name in ["branch_sales", "sales_latest_date"]:

        return retrieve_context(
            intent=tool_name
        )

    # ========================================================
    # B. INVENTORY
    # ========================================================

    elif tool_name == "stock_status":

        branch_name = parameters.get("branch_name")
        ingredient_name = parameters.get("ingredient_name")

        if branch_name is not None:
            if not isinstance(branch_name, str):
                raise ValueError("Nama outlet harus berupa teks.")

            if not any(
                outlet.lower() in branch_name.lower()
                or branch_name.lower() in outlet.lower()
                for outlet in VALID_OUTLETS
            ):
                raise ValueError("Nama outlet tidak valid.")

        if ingredient_name is not None:
            if not isinstance(ingredient_name, str):
                raise ValueError(
                    "Nama bahan baku harus berupa teks."
                )

        return retrieve_context(
            intent="stock_status",
            params={
                "branch_name": branch_name,
                "ingredient_name": ingredient_name
            }
        )

    elif tool_name == "stock_summary":

        branch_name = parameters.get("branch_name")

        if branch_name is not None:
            if not isinstance(branch_name, str):
                raise ValueError("Nama outlet harus berupa teks.")

            if not any(
                outlet.lower() in branch_name.lower()
                or branch_name.lower() in outlet.lower()
                for outlet in VALID_OUTLETS
            ):
                raise ValueError("Nama outlet tidak valid.")

        return retrieve_context(
            intent="stock_summary",
            params={"branch_name": branch_name}
        )

    # ========================================================
    # C. PRODUCT ANALYSIS
    # ========================================================

    elif tool_name in ["top_products", "rare_products"]:

        limit = parameters.get("limit", 10)

        if isinstance(limit, bool):
            raise ValueError("Limit harus berupa bilangan bulat.")

        try:
            if isinstance(limit, str):
                limit = limit.strip()

            if isinstance(limit, float) and not limit.is_integer():
                raise ValueError

            limit = int(limit)

        except (ValueError, TypeError):
            raise ValueError("Limit harus berupa bilangan bulat.")

        if not 1 <= limit <= 50:
            raise ValueError("Limit harus antara 1 sampai 50.")

        return retrieve_context(
            intent=tool_name,
            params={"limit": limit}
        )

    # ========================================================
    # D. FORECASTING
    # ========================================================

    elif tool_name == "forecast":

        outlet = parameters.get("outlet")
        n_days = parameters.get(
            "n_days",
            DEFAULT_FORECAST_DAYS
        )

        if outlet is not None and outlet not in VALID_OUTLETS:
            raise ValueError("Nama outlet tidak valid.")

        if isinstance(n_days, bool) or not isinstance(n_days, int):
            raise ValueError("n_days harus berupa bilangan bulat.")

        if not 1 <= n_days <= MAX_FORECAST_DAYS:
            raise ValueError("n_days harus antara 1 sampai 30.")

        return retrieve_context(
            intent="forecast",
            params={
                "outlet": outlet,
                "n_days": n_days
            }
        )

    # ========================================================
    # E. SENTIMENT ANALYSIS
    # ========================================================

    elif tool_name == "comment_sentiment_analysis":

        analysis_type = parameters.get(
            "analysis_type",
            "summary"
        )

        start_date = parameters.get("start_date")
        end_date = parameters.get("end_date")
        outlet_name = parameters.get("outlet_name")

        valid_analysis_types = [
            "summary",
            "outlet",
            "trend",
            "comments"
        ]

        if analysis_type not in valid_analysis_types:
            raise ValueError(
                "Jenis analisis sentimen tidak valid."
            )

        # Validasi tanggal
        for date_value, field_name in [
            (start_date, "start_date"),
            (end_date, "end_date")
        ]:
            if date_value is not None:
                if not isinstance(date_value, str):
                    raise ValueError(
                        f"{field_name} harus berupa teks YYYY-MM-DD."
                    )

                try:
                    from datetime import date
                    date.fromisoformat(date_value)
                except ValueError:
                    raise ValueError(
                        f"Format {field_name} harus YYYY-MM-DD."
                    )

        # Validasi rentang tanggal
        if start_date and end_date:
            if start_date > end_date:
                raise ValueError(
                    "start_date tidak boleh melebihi end_date."
                )

        # Validasi outlet
        if outlet_name is not None:
            if not isinstance(outlet_name, str):
                raise ValueError(
                    "Nama outlet harus berupa teks."
                )

            if not any(
                outlet.lower() in outlet_name.lower()
                or outlet_name.lower() in outlet.lower()
                for outlet in VALID_OUTLETS
            ):
                raise ValueError(
                    "Nama outlet tidak valid."
                )

        # Parameter dasar
        sentiment_params = {
            "analysis_type": analysis_type,
            "start_date": start_date,
            "end_date": end_date,
            "outlet_name": outlet_name
        }

        # Validasi dan pengaturan berdasarkan jenis analisis
        if analysis_type == "summary":

            pass

        elif analysis_type == "outlet":

            pass

        elif analysis_type == "trend":

            period = parameters.get("period", "day")

            if period not in ["day", "week", "month"]:
                raise ValueError(
                    "Period harus day, week, atau month."
                )

            sentiment_params["period"] = period

        elif analysis_type == "comments":

            sentiment_label = parameters.get(
                "sentiment_label"
            )

            allowed_labels = [
                "positive",
                "neutral",
                "negative"
            ]

            if sentiment_label is not None:
                if not isinstance(sentiment_label, str):
                    raise ValueError(
                        "Kategori sentimen harus berupa teks."
                    )

                sentiment_label = sentiment_label.lower()

                if sentiment_label not in allowed_labels:
                    raise ValueError(
                        "Kategori sentimen tidak valid."
                    )

            limit = parameters.get("limit", 10)

            if isinstance(limit, bool):
                raise ValueError(
                    "Limit harus berupa bilangan bulat."
                )

            try:
                if isinstance(limit, float) and not limit.is_integer():
                    raise ValueError

                limit = int(limit)

            except (ValueError, TypeError):
                raise ValueError(
                    "Limit harus berupa bilangan bulat."
                )

            if not 1 <= limit <= 100:
                raise ValueError(
                    "Limit harus antara 1 sampai 100."
                )

            sentiment_params["sentiment_label"] = sentiment_label
            sentiment_params["limit"] = limit

        return retrieve_context(
            intent="comment_sentiment_analysis",
            params=sentiment_params
        )

    raise ValueError(
        f"Tool belum memiliki executor: {tool_name}"
    )

# ============================================================
# 7. EXECUTE MULTIPLE TOOLS
# ============================================================

def execute_tools(decision):

    if not isinstance(decision, dict):
        raise ValueError("Decision harus berupa dictionary.")

    if not decision.get("supported"):
        return []

    selected_tools = decision.get("tools", [])

    if not isinstance(selected_tools, list):
        raise ValueError("Tools harus berupa list.")

    if len(selected_tools) > MAX_TOOL_CALLS:
        raise ValueError(
            f"Maksimal {MAX_TOOL_CALLS} pemanggilan tools."
        )

    results = []

    for index, tool in enumerate(selected_tools, start=1):

        tool_name = tool["name"]
        parameters = tool.get("parameters", {})

        logger.info(
            "Menjalankan tool %s/%s: %s",
            index,
            len(selected_tools),
            tool_name
        )

        try:

            result = execute_tool(
                tool_name=tool_name,
                parameters=parameters
            )

            results.append({
                "tool": tool_name,
                "parameters": parameters,
                "success": True,
                "result": result
            })

        except Exception as e:

            logger.exception(
                "Tool %s gagal dijalankan.",
                tool_name
            )

            results.append({
                "tool": tool_name,
                "parameters": parameters,
                "success": False,
                "error": str(e)
            })

    return results


# ============================================================
# 8. GENERATE FINAL ANSWER
# ============================================================

def generate_final_answer(
    user_message,
    tool_results,
    history=None
):

    successful_results = [
        item for item in tool_results
        if item["success"]
    ]

    if not successful_results:
        return (
            "Maaf, saya belum berhasil memperoleh "
            "informasi yang diperlukan untuk menjawab "
            "pertanyaan Anda."
        )

    context_data = []

    for item in successful_results:

        context = item["result"]

        context_data.append({
            "tool": item["tool"],
            "parameters": item["parameters"],
            "source": context["source"],
            "content": context["content"]
        })

    context_text = json.dumps(
        context_data,
        ensure_ascii=False,
        indent=2
    )

    system_instruction = f"""
Kamu adalah {CHATBOT_NAME}, asisten analisis
dan informasi untuk UMKM Pizza Fuzta.

Tugasmu adalah menjawab pertanyaan pengguna
berdasarkan hasil tools yang diberikan.

ATURAN:

1. Gunakan informasi dari hasil tools sebagai
   sumber utama jawaban.
2. Jangan mengarang angka, fakta, atau hasil analisis.
3. Jika data tidak tersedia, sampaikan dengan jujur.
4. Jika pengguna meminta perbandingan, bandingkan
   seluruh data yang relevan.
5. Jika pengguna meminta analisis, berikan interpretasi
   yang mudah dipahami.
6. Gunakan Bahasa Indonesia yang natural.
7. Format angka uang dalam Rupiah.
8. Jangan menampilkan JSON mentah kepada pengguna.
9. Bedakan data aktual dengan hasil prediksi.
10. Jangan menyatakan prediksi sebagai hasil aktual.
11. Jika hasil tool gagal, jangan mengarang hasilnya.

HASIL TOOLS:
{context_text}
"""

    messages = []

    if history:
        messages.extend(history[-6:])

    messages.append({
        "role": "user",
        "content": user_message
    })

    result = generate_response(
        messages=messages,
        system_instruction=system_instruction,
        temperature=0.3,
        max_tokens= 1500
    )

    return result["response"]


# ============================================================
# 9. FALLBACK RESPONSE
# ============================================================

def get_fallback_response():

    return """Maaf, saya belum bisa menjawab pertanyaan tersebut.

Saya sarankan Anda mengetik salah satu pertanyaan berikut:

1. Berapa pendapatan Pizza Fuzta hari ini?
2. Berapa omzet Pizza Fuzta bulan ini?
3. Outlet mana yang memiliki penjualan tertinggi?
4. Bahan baku apa yang stoknya paling sedikit?
5. Bahan baku apa yang sudah habis?
6. Bagaimana kondisi stok bahan baku?
7. Apa produk yang paling banyak terjual?
8. Apa produk yang paling jarang dibeli?
9. Berapa prediksi omzet Pizza Fuzta besok?
10. Berapa prediksi omzet kedua outlet untuk 7 hari ke depan?
11. Tunjukkan dashboard penjualan.
12. Bagaimana analisis sentimen pelanggan Pizza Fuzta?
13. Bagaimana perbandingan sentimen pelanggan kedua outlet?
14. Tampilkan 10 komentar negatif pelanggan Pizza Fuzta.
Silakan pilih salah satu pertanyaan atau tanyakan
hal lain yang berkaitan dengan data Pizza Fuzta."""



# ============================================================
# 10. MAIN CHAT FUNCTION
# ============================================================

def chat(user_message, history=None):

    if history is None:
        history = []

    if not isinstance(user_message, str) or not user_message.strip():
        return {
            "success": False,
            "response": "Silakan masukkan pertanyaan terlebih dahulu.",
            "history": history
        }

    user_message = user_message.strip()

    try:

        # ----------------------------------------------------
        # A. DETEKSI PERMINTAAN DASHBOARD
        # ----------------------------------------------------

        message_lower = user_message.lower()

        dashboard_keywords = [
            "dashboard",
            "dasbor"
        ]

        dashboard_actions = [
            "tampilkan",
            "tunjukkan",
            "lihat",
            "buka",
            "akses",
            "berikan",
            "kasih"
        ]

        is_dashboard_request = (
            any(keyword in message_lower for keyword in dashboard_keywords)
            and (
                any(action in message_lower for action in dashboard_actions)
                or "dashboard" in message_lower
                or "dasbor" in message_lower
            )
        )

        if is_dashboard_request:

            dashboard_url = "https://pizza-fuzta-owner-dashboard-q4abqbnshmbpuomohhrneu.streamlit.app/"

            answer = (
                "Silakan akses Dashboard Penjualan Pizza Fuzta melalui tautan berikut:\n"
                f"{dashboard_url}"
            )

            updated_history = history + [
                {"role": "user", "content": user_message},
                {"role": "assistant", "content": answer}
            ]

            return {
                "success": True,
                "response": answer,
                "history": updated_history
            }

        # ----------------------------------------------------
        # B. UNDERSTAND QUESTION
        # ----------------------------------------------------

        decision = understand_question(
            user_message=user_message,
            history=history
        )

        # Pertanyaan di luar konteks
        if not decision["supported"]:

            answer = get_fallback_response()

            return {
                "success": True,
                "response": answer,
                "history": history + [
                    {"role": "user", "content": user_message},
                    {"role": "assistant", "content": answer}
                ]
            }

        # ----------------------------------------------------
        # C. EXECUTE TOOLS
        # ----------------------------------------------------

        if not decision["tools"]:
            raise ValueError("Tool Selector tidak memilih tools.")

        tool_results = execute_tools(decision)

        successful_results = [
            item for item in tool_results
            if item.get("success") is True
        ]

        if not successful_results:
            raise RuntimeError("Semua pemanggilan tools gagal.")

        # ----------------------------------------------------
        # D. GENERATE FINAL ANSWER
        # ----------------------------------------------------

        answer = generate_final_answer(
            user_message=user_message,
            tool_results=tool_results,
            history=history
        )

        # ----------------------------------------------------
        # E. UPDATE CONVERSATION HISTORY
        # ----------------------------------------------------

        updated_history = history + [
            {"role": "user", "content": user_message},
            {"role": "assistant", "content": answer}
        ]

        return {
            "success": True,
            "response": answer,
            "history": updated_history
        }

    except Exception as e:

        logger.exception("Chatbot gagal memproses pertanyaan.")

        error_message = str(e).lower()

        # ----------------------------------------------------
        # F. TOKEN / API QUOTA ERROR
        # ----------------------------------------------------

        token_errors = [
            "resource_exhausted",
            "quota exceeded",
            "quota_exceeded",
            "insufficient_quota",
            "token quota",
            "rate limit exceeded"
        ]

        if any(error in error_message for error in token_errors):

            answer = "Maaf token habis, coba lagi nanti."

        # ----------------------------------------------------
        # G. OTHER SYSTEM ERRORS
        # ----------------------------------------------------

        else:

            answer = "Maaf sistem sedang dalam gangguan."

        return {
            "success": False,
            "response": answer,
            "history": history
        }
