
import pandas as pd
from sqlalchemy import text

from src.database import engine


# ==================================================
# 1. SALES TODAY
# ==================================================

def get_sales_today(branch_name=None):

    query = text("""
        SELECT
            outlet,
            COALESCE(SUM(total_sales), 0) AS total_omzet,
            COUNT(*) AS jumlah_transaksi
        FROM transactions_real
        WHERE DATE(order_time) = CURRENT_DATE
          AND (
              :branch_name IS NULL
              OR outlet ILIKE :branch_name
          )
        GROUP BY outlet
        ORDER BY total_omzet DESC;
    """)

    params = {
        "branch_name": (
            f"%{branch_name}%"
            if branch_name else None
        )
    }

    with engine.connect() as conn:
        df = pd.read_sql(query, conn, params=params)

    return df


# ==================================================
# 2. SALES THIS MONTH
# ==================================================

def get_sales_month(branch_name=None):

    query = text("""
        SELECT
            outlet,
            COALESCE(SUM(total_sales), 0) AS total_omzet,
            COUNT(*) AS jumlah_transaksi
        FROM transactions_real
        WHERE
            order_time >= DATE_TRUNC('month', CURRENT_DATE)
            AND order_time < DATE_TRUNC('month', CURRENT_DATE)
                              + INTERVAL '1 month'
            AND (
                :branch_name IS NULL
                OR outlet ILIKE :branch_name
            )
        GROUP BY outlet
        ORDER BY total_omzet DESC;
    """)

    params = {
        "branch_name": (
            f"%{branch_name}%"
            if branch_name else None
        )
    }

    with engine.connect() as conn:
        df = pd.read_sql(query, conn, params=params)

    return df


# ==================================================
# 3. SALES BY BRANCH
# ==================================================

def get_branch_sales():

    query = text("""
        SELECT
            outlet,
            COALESCE(SUM(total_sales), 0) AS total_omzet,
            COUNT(*) AS jumlah_transaksi,
            COUNT(DISTINCT DATE(order_time)) AS jumlah_hari
        FROM transactions_real
        GROUP BY outlet
        ORDER BY total_omzet DESC;
    """)

    with engine.connect() as conn:
        df = pd.read_sql(query, conn)

    return df


# ==================================================
# 4. GET LATEST SALES DATE
# ==================================================

def get_latest_sales_date():

    query = text("""
        SELECT DATE(MAX(order_time))
        FROM transactions_real;
    """)

    with engine.connect() as conn:
        result = conn.execute(query).scalar()

    return result


# ==================================================
# 5. GET SALES ON LATEST DATE
# ==================================================

def get_sales_latest_date():

    query = text("""
        SELECT
            DATE(order_time) AS tanggal,
            outlet,
            SUM(total_sales) AS total_omzet,
            COUNT(*) AS jumlah_transaksi
        FROM transactions_real
        WHERE DATE(order_time) = (
            SELECT DATE(MAX(order_time))
            FROM transactions_real
        )
        GROUP BY DATE(order_time), outlet
        ORDER BY total_omzet DESC;
    """)

    with engine.connect() as conn:
        df = pd.read_sql(query, conn)

    return df


# ==================================================
# 6. GET DAILY SALES HISTORY FOR FORECASTING
# ==================================================

def get_daily_sales_history(
    start_date=None,
    end_date=None,
    branch_name=None
):

    query = text("""
        SELECT
            DATE(order_time) AS tanggal,
            outlet,
            SUM(total_sales) AS total_sales,
            COUNT(*) AS jumlah_transaksi
        FROM transactions_real
        WHERE order_time IS NOT NULL

          AND (
              CAST(:start_date AS DATE) IS NULL
              OR DATE(order_time) >= CAST(:start_date AS DATE)
          )

          AND (
              CAST(:end_date AS DATE) IS NULL
              OR DATE(order_time) <= CAST(:end_date AS DATE)
          )

          AND (
              :branch_name IS NULL
              OR outlet ILIKE :branch_name
          )

        GROUP BY
            DATE(order_time),
            outlet

        ORDER BY
            outlet,
            tanggal;
    """)

    params = {
        "start_date": start_date,
        "end_date": end_date,
        "branch_name": (
            f"%{branch_name}%"
            if branch_name else None
        )
    }

    with engine.connect() as conn:
        df = pd.read_sql(
            query,
            conn,
            params=params
        )

    if not df.empty:
        df["tanggal"] = pd.to_datetime(df["tanggal"])

    return df
