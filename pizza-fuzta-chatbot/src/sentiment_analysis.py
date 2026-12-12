
import pandas as pd
from sqlalchemy import text

from src.database import engine


# ==================================================
# 1. SENTIMENT SUMMARY
# ==================================================

def get_sentiment_summary(
    start_date=None,
    end_date=None,
    outlet_name=None
):
    """
    Menghitung jumlah dan persentase sentimen
    positif, netral, dan negatif.

    Hanya menggunakan komentar yang sudah dianalisis.
    Jika sebuah komentar memiliki beberapa hasil prediksi,
    digunakan hasil analisis terbaru.
    """

    query = text("""
        WITH latest_sentiment AS (
            SELECT DISTINCT ON (comment_id)
                comment_id,
                sentiment_label,
                analyzed_at
            FROM comment_sentiment
            ORDER BY comment_id, analyzed_at DESC
        ),

        sentiment_data AS (
            SELECT
                cs.sentiment_label
            FROM customer_comments cc
            INNER JOIN latest_sentiment cs
                ON cc.comment_id = cs.comment_id

            WHERE
                (
                    CAST(:start_date AS DATE) IS NULL
                    OR DATE(cc.comment_date) >= CAST(:start_date AS DATE)
                )

                AND (
                    CAST(:end_date AS DATE) IS NULL
                    OR DATE(cc.comment_date) <= CAST(:end_date AS DATE)
                )

                AND (
                    :outlet_name IS NULL
                    OR cc.outlet_name ILIKE :outlet_name
                )
        )

        SELECT
            COUNT(*) AS total_komentar,

            COUNT(*) FILTER (
                WHERE sentiment_label = 'positive'
            ) AS positif,

            COUNT(*) FILTER (
                WHERE sentiment_label = 'neutral'
            ) AS netral,

            COUNT(*) FILTER (
                WHERE sentiment_label = 'negative'
            ) AS negatif,

            ROUND(
                COUNT(*) FILTER (
                    WHERE sentiment_label = 'positive'
                ) * 100.0 / NULLIF(COUNT(*), 0),
                2
            ) AS persentase_positif,

            ROUND(
                COUNT(*) FILTER (
                    WHERE sentiment_label = 'neutral'
                ) * 100.0 / NULLIF(COUNT(*), 0),
                2
            ) AS persentase_netral,

            ROUND(
                COUNT(*) FILTER (
                    WHERE sentiment_label = 'negative'
                ) * 100.0 / NULLIF(COUNT(*), 0),
                2
            ) AS persentase_negatif

        FROM sentiment_data;
    """)

    params = {
        "start_date": start_date,
        "end_date": end_date,
        "outlet_name": (
            f"%{outlet_name}%"
            if outlet_name else None
        )
    }

    with engine.connect() as conn:
        df = pd.read_sql(
            query,
            conn,
            params=params
        )

    return df


# ==================================================
# 2. SENTIMENT BY OUTLET
# ==================================================

def get_sentiment_by_outlet(
    start_date=None,
    end_date=None
):
    """
    Menghitung jumlah dan persentase sentimen
    berdasarkan outlet.
    """

    query = text("""
        WITH latest_sentiment AS (
            SELECT DISTINCT ON (comment_id)
                comment_id,
                sentiment_label
            FROM comment_sentiment
            ORDER BY comment_id, analyzed_at DESC
        )

        SELECT
            COALESCE(
                cc.outlet_name,
                'Umum / Tidak ditentukan'
            ) AS outlet,

            COUNT(*) AS total_komentar,

            COUNT(*) FILTER (
                WHERE cs.sentiment_label = 'positive'
            ) AS positif,

            COUNT(*) FILTER (
                WHERE cs.sentiment_label = 'neutral'
            ) AS netral,

            COUNT(*) FILTER (
                WHERE cs.sentiment_label = 'negative'
            ) AS negatif

        FROM customer_comments cc

        INNER JOIN latest_sentiment cs
            ON cc.comment_id = cs.comment_id

        WHERE
            (
                CAST(:start_date AS DATE) IS NULL
                OR DATE(cc.comment_date) >= CAST(:start_date AS DATE)
            )

            AND (
                CAST(:end_date AS DATE) IS NULL
                OR DATE(cc.comment_date) <= CAST(:end_date AS DATE)
            )

        GROUP BY cc.outlet_name

        ORDER BY total_komentar DESC;
    """)

    params = {
        "start_date": start_date,
        "end_date": end_date
    }

    with engine.connect() as conn:
        df = pd.read_sql(
            query,
            conn,
            params=params
        )

    return df


# ==================================================
# 3. SENTIMENT TREND
# ==================================================

def get_sentiment_trend(
    period="day",
    start_date=None,
    end_date=None,
    outlet_name=None
):
    """
    Melihat perkembangan sentimen berdasarkan waktu.

    period:
    - day
    - week
    - month
    """

    allowed_periods = ["day", "week", "month"]

    if period not in allowed_periods:
        raise ValueError(
            "period harus day, week, atau month."
        )

    query = text("""
        WITH latest_sentiment AS (
            SELECT DISTINCT ON (comment_id)
                comment_id,
                sentiment_label
            FROM comment_sentiment
            ORDER BY comment_id, analyzed_at DESC
        )

        SELECT
            DATE_TRUNC(
                :period,
                cc.comment_date
            ) AS periode,

            COUNT(*) AS total_komentar,

            COUNT(*) FILTER (
                WHERE cs.sentiment_label = 'positive'
            ) AS positif,

            COUNT(*) FILTER (
                WHERE cs.sentiment_label = 'neutral'
            ) AS netral,

            COUNT(*) FILTER (
                WHERE cs.sentiment_label = 'negative'
            ) AS negatif

        FROM customer_comments cc

        INNER JOIN latest_sentiment cs
            ON cc.comment_id = cs.comment_id

        WHERE
            (
                CAST(:start_date AS DATE) IS NULL
                OR DATE(cc.comment_date) >= CAST(:start_date AS DATE)
            )

            AND (
                CAST(:end_date AS DATE) IS NULL
                OR DATE(cc.comment_date) <= CAST(:end_date AS DATE)
            )

            AND (
                :outlet_name IS NULL
                OR cc.outlet_name ILIKE :outlet_name
            )

        GROUP BY periode
        ORDER BY periode;
    """)

    params = {
        "period": period,
        "start_date": start_date,
        "end_date": end_date,
        "outlet_name": (
            f"%{outlet_name}%"
            if outlet_name else None
        )
    }

    with engine.connect() as conn:
        df = pd.read_sql(
            query,
            conn,
            params=params
        )

    return df


# ==================================================
# 4. SENTIMENT COMMENTS
# ==================================================

def get_sentiment_comments(
    sentiment_label=None,
    limit=10,
    start_date=None,
    end_date=None,
    outlet_name=None
):
    """
    Mengambil contoh komentar berdasarkan kategori sentimen.
    """

    allowed_labels = [
        "positive",
        "neutral",
        "negative"
    ]

    if sentiment_label is not None:
        sentiment_label = sentiment_label.lower()

        if sentiment_label not in allowed_labels:
            raise ValueError(
                "sentiment_label harus positive, neutral, atau negative."
            )

    limit = int(limit)

    if limit < 1 or limit > 100:
        raise ValueError(
            "limit harus antara 1 sampai 100."
        )

    query = text("""
        WITH latest_sentiment AS (
            SELECT DISTINCT ON (comment_id)
                comment_id,
                sentiment_label,
                confidence,
                analyzed_at
            FROM comment_sentiment
            ORDER BY comment_id, analyzed_at DESC
        )

        SELECT
            cc.comment_id,
            cc.outlet_name,
            cc.comment_text,
            cc.comment_date,
            cs.sentiment_label,
            cs.confidence,
            cs.analyzed_at

        FROM customer_comments cc

        INNER JOIN latest_sentiment cs
            ON cc.comment_id = cs.comment_id

        WHERE
            (
                :sentiment_label IS NULL
                OR cs.sentiment_label = :sentiment_label
            )

            AND (
                CAST(:start_date AS DATE) IS NULL
                OR DATE(cc.comment_date) >= CAST(:start_date AS DATE)
            )

            AND (
                CAST(:end_date AS DATE) IS NULL
                OR DATE(cc.comment_date) <= CAST(:end_date AS DATE)
            )

            AND (
                :outlet_name IS NULL
                OR cc.outlet_name ILIKE :outlet_name
            )

        ORDER BY cc.comment_date DESC

        LIMIT :limit;
    """)

    params = {
        "sentiment_label": sentiment_label,
        "start_date": start_date,
        "end_date": end_date,
        "outlet_name": (
            f"%{outlet_name}%"
            if outlet_name else None
        ),
        "limit": limit
    }

    with engine.connect() as conn:
        df = pd.read_sql(
            query,
            conn,
            params=params
        )

    return df


print("Sentiment analysis module berhasil dimuat.")
