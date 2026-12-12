
import pandas as pd


# ============================================================
# 1. FORMAT DATA MENJADI KONTEN RAG
# ============================================================

def format_dataframe(df, title=None):
    """
    Mengubah DataFrame menjadi teks agar dapat digunakan
    sebagai konteks oleh LLM.
    """

    if df is None or df.empty:
        return "Data tidak ditemukan."

    result = df.to_string(
        index=False
    )

    if title:
        result = f"{title}\n{result}"

    return result


# ============================================================
# 2. FORMAT DICTIONARY MENJADI KONTEN RAG
# ============================================================

def format_dictionary(data, title=None):
    """
    Mengubah dictionary menjadi teks.
    """

    if not data:
        return "Informasi tidak ditemukan."

    lines = []

    if title:
        lines.append(title)

    for key, value in data.items():
        lines.append(f"{key}: {value}")

    return "\n".join(lines)


# ============================================================
# 3. STRUKTUR HASIL RETRIEVAL
# ============================================================

def create_context(
    intent,
    content,
    source=None
):
    """
    Membuat struktur konteks hasil retrieval.
    """

    return {
        "intent": intent,
        "source": source,
        "content": content
    }


# ============================================================
# 4. GABUNGKAN HASIL RETRIEVAL MENJADI KONTEKS LLM
# ============================================================

def combine_context(contexts):
    """
    Menggabungkan beberapa hasil retrieval
    menjadi satu konteks untuk LLM.
    """

    if not contexts:
        return "Tidak ada informasi relevan yang ditemukan."

    sections = []

    for context in contexts:

        section = (
            f"Sumber: {context['source']}\n"
            f"Informasi:\n{context['content']}"
        )

        sections.append(section)

    return "\n\n".join(sections)


print("RAG foundation berhasil dimuat.")



# ============================================================
# 5. RETRIEVAL DATA PIZZA FUZTA
# ============================================================

def retrieve_context(intent, params=None):
    """
    Mengambil data aktual berdasarkan intent pengguna.

    Intent yang didukung:
    - sales_today
    - sales_month
    - branch_sales
    - sales_latest_date
    - stock_status
    - stock_summary
    - top_products
    - rare_products
    - forecast
    """

    if params is None:
        params = {}

    # --------------------------------------------------------
    # A. SALES
    # --------------------------------------------------------

    if intent == "sales_today":

        from src.sales import get_sales_today

        df = get_sales_today(
            branch_name=params.get("branch_name")
        )

        content = format_dataframe(
            df,
            title="Data Penjualan Hari Ini"
        )

        return create_context(
            intent,
            content,
            source="PostgreSQL - Sales"
        )

    elif intent == "sales_month":

        from src.sales import get_sales_month

        df = get_sales_month(
            branch_name=params.get("branch_name")
        )

        content = format_dataframe(
            df,
            title="Data Penjualan Bulan Ini"
        )

        return create_context(
            intent,
            content,
            source="PostgreSQL - Sales"
        )

    elif intent == "branch_sales":

        from src.sales import get_branch_sales

        df = get_branch_sales()

        content = format_dataframe(
            df,
            title="Perbandingan Penjualan Antar Outlet"
        )

        return create_context(
            intent,
            content,
            source="PostgreSQL - Sales"
        )

    elif intent == "sales_latest_date":

        from src.sales import (
            get_latest_sales_date,
            get_sales_latest_date
        )

        latest_date = get_latest_sales_date()
        df = get_sales_latest_date()

        content = (
            f"Tanggal penjualan terakhir: {latest_date}\n\n"
            + format_dataframe(
                df,
                title="Penjualan pada Tanggal Terakhir"
            )
        )

        return create_context(
            intent,
            content,
            source="PostgreSQL - Sales"
        )

    # --------------------------------------------------------
    # B. INVENTORY
    # --------------------------------------------------------

    elif intent == "stock_status":

        from src.inventory import get_stock_status

        df = get_stock_status(
            branch_name=params.get("branch_name"),
            ingredient_name=params.get("ingredient_name")
        )

        content = format_dataframe(
            df,
            title="Status Stok Bahan Baku"
        )

        return create_context(
            intent,
            content,
            source="PostgreSQL - Inventory"
        )

    elif intent == "stock_summary":

        from src.inventory import get_stock_summary

        data = get_stock_summary(
            branch_name=params.get("branch_name")
        )

        content = format_dictionary(
            data,
            title="Ringkasan Stok Bahan Baku"
        )

        return create_context(
            intent,
            content,
            source="PostgreSQL - Inventory"
        )

    # --------------------------------------------------------
    # C. PRODUCT ANALYSIS
    # --------------------------------------------------------

    elif intent == "top_products":

        from src.product_analysis import get_top_products

        limit = int(params.get("limit", 10))

        if limit < 1 or limit > 50:
            raise ValueError("limit harus antara 1 sampai 50.")

        df = get_top_products(limit=limit)

        content = format_dataframe(
            df,
            title="Menu Paling Banyak Dibeli"
        )

        return create_context(
            intent,
            content,
            source="PostgreSQL - Product Analysis"
        )

    elif intent == "rare_products":

        from src.product_analysis import get_rare_products

        limit = int(params.get("limit", 10))

        if limit < 1 or limit > 50:
            raise ValueError("limit harus antara 1 sampai 50.")

        df = get_rare_products(limit=limit)

        content = format_dataframe(
            df,
            title="Menu yang Jarang Dibeli"
        )

        return create_context(
            intent,
            content,
            source="PostgreSQL - Product Analysis"
        )

    # --------------------------------------------------------
    # D. FORECASTING
    # --------------------------------------------------------

    elif intent == "forecast":

        from src.sales import get_daily_sales_history
        from src.forecasting import forecast_omzet

        outlet = params.get("outlet")
        n_days = int(params.get("n_days", 7))
        end_date = params.get("end_date")

        if n_days < 1 or n_days > 30:
            raise ValueError(
                "n_days harus antara 1 sampai 30."
            )

        df_sales = get_daily_sales_history()

        df_forecast, _ = forecast_omzet(
            df_sales=df_sales,
            outlet=outlet,
            n_days=n_days,
            end_date=end_date
        )

        content = format_dataframe(
            df_forecast,
            title=f"Prediksi Omzet untuk {n_days} Hari"
        )

        return create_context(
            intent,
            content,
            source="BiLSTM + Random Forest"
        )


    # --------------------------------------------------------
    # E. SENTIMENT ANALYSIS
    # --------------------------------------------------------

    elif intent == "comment_sentiment_analysis":

        from src.sentiment_analysis import (
            get_sentiment_summary,
            get_sentiment_by_outlet,
            get_sentiment_trend,
            get_sentiment_comments
        )

        analysis_type = params.get("analysis_type", "summary")

        start_date = params.get("start_date")
        end_date = params.get("end_date")
        outlet_name = params.get("outlet_name")

        if analysis_type == "summary":

            df = get_sentiment_summary(
                start_date=start_date,
                end_date=end_date,
                outlet_name=outlet_name
            )

            title = "Ringkasan Analisis Sentimen Pelanggan"

        elif analysis_type == "outlet":

            df = get_sentiment_by_outlet(
                start_date=start_date,
                end_date=end_date
            )

            title = "Analisis Sentimen Berdasarkan Outlet"

        elif analysis_type == "trend":

            period = params.get("period", "day")

            df = get_sentiment_trend(
                period=period,
                start_date=start_date,
                end_date=end_date,
                outlet_name=outlet_name
            )

            title = "Tren Sentimen Pelanggan"

        elif analysis_type == "comments":

            sentiment_label = params.get("sentiment_label")
            limit = int(params.get("limit", 10))

            df = get_sentiment_comments(
                sentiment_label=sentiment_label,
                limit=limit,
                start_date=start_date,
                end_date=end_date,
                outlet_name=outlet_name
            )

            title = "Daftar Komentar Pelanggan"

        else:

            raise ValueError(
                "analysis_type harus summary, outlet, trend, atau comments."
            )

        content = format_dataframe(
            df,
            title=title
        )

        return create_context(
            intent,
            content,
            source="PostgreSQL - Sentiment Analysis"
        )

    # --------------------------------------------------------
    # F. INTENT TIDAK DIKENAL
    # --------------------------------------------------------

    else:

        raise ValueError(
            f"Intent tidak dikenal: {intent}"
        )
