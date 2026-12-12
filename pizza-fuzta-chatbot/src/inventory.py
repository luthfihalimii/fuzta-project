
import pandas as pd
from sqlalchemy import text

from src.database import engine


# ==========================================
# 1. GET STOCK STATUS
# ==========================================

def get_stock_status(branch_name=None, ingredient_name=None):

    query = text("""
        SELECT
            b.name AS outlet,
            i.name AS bahan_baku,
            sb.quantity AS jumlah_stok,
            u.code AS kode_satuan,
            u.name AS satuan,
            i.low_stock_threshold AS batas_minimum,

            CASE
                WHEN sb.quantity <= 0 THEN 'Habis'
                WHEN sb.quantity <= i.low_stock_threshold THEN 'Menipis'
                ELSE 'Aman'
            END AS kondisi_stok

        FROM stock_balances sb

        JOIN branches b
            ON sb.branch_id = b.id

        JOIN ingredients i
            ON sb.ingredient_id = i.id

        JOIN units u
            ON i.base_unit_id = u.id

        WHERE
            (:branch_name IS NULL
                OR b.name ILIKE :branch_name)

            AND

            (:ingredient_name IS NULL
                OR i.name ILIKE :ingredient_name)

        ORDER BY
            b.name,
            i.name;
    """)

    params = {
        "branch_name": (
            f"%{branch_name}%"
            if branch_name else None
        ),
        "ingredient_name": (
            f"%{ingredient_name}%"
            if ingredient_name else None
        )
    }

    with engine.connect() as conn:

        df = pd.read_sql(
            query,
            conn,
            params=params
        )

    return df


# ==========================================
# 2. GET STOCK SUMMARY
# ==========================================

def get_stock_summary(branch_name=None):

    df = get_stock_status(branch_name=branch_name)

    if df.empty:
        return {
            "total_bahan": 0,
            "aman": 0,
            "menipis": 0,
            "habis": 0
        }

    summary = {
        "total_bahan": len(df),
        "aman": int((df["kondisi_stok"] == "Aman").sum()),
        "menipis": int((df["kondisi_stok"] == "Menipis").sum()),
        "habis": int((df["kondisi_stok"] == "Habis").sum())
    }

    return summary
