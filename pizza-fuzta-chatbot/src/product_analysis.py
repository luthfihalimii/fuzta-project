
import pandas as pd
from sqlalchemy import text

from src.database import engine


# ==========================================
# 1. GET PRODUCT FREQUENCY
# ==========================================

def get_product_frequency():

    query = text("""
        WITH product_split AS (
            SELECT
                t.transaction_number,
                LOWER(TRIM(p.menu)) AS menu
            FROM transactions_real t

            CROSS JOIN LATERAL
                REGEXP_SPLIT_TO_TABLE(t.product, ',') AS p(menu)

            WHERE
                t.product IS NOT NULL
                AND TRIM(p.menu) <> ''
        )

        SELECT
            menu,
            COUNT(DISTINCT transaction_number)
                AS frekuensi_transaksi,
            COUNT(*) AS jumlah_kemunculan

        FROM product_split

        GROUP BY menu

        ORDER BY frekuensi_transaksi DESC;
    """)

    with engine.connect() as conn:
        df = pd.read_sql(query, conn)

    return df


# ==========================================
# 2. MOST PURCHASED PRODUCTS
# ==========================================

def get_top_products(limit=10):

    df = get_product_frequency()

    return (
        df.sort_values(
            by="frekuensi_transaksi",
            ascending=False
        )
        .head(limit)
        .reset_index(drop=True)
    )


# ==========================================
# 3. RARELY PURCHASED PRODUCTS
# ==========================================

def get_rare_products(limit=10):

    df = get_product_frequency()

    return (
        df.sort_values(
            by=["frekuensi_transaksi", "menu"],
            ascending=[True, True]
        )
        .head(limit)
        .reset_index(drop=True)
    )
