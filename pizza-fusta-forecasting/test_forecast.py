"""Exercise the PostgreSQL loader and standalone model without touching existing tables."""

import unittest

from sqlalchemy import text

from src.data_loader import get_daily_sales_history
from src.database import engine
from src.forecasting import forecast_omzet


class ForecastTest(unittest.TestCase):
    def test_synthetic_history(self):
        self.assertEqual(engine.url.database, "pizza_fruzta_ai_test")
        with engine.begin() as connection:
            connection.execute(
                text("""
                CREATE TEMP TABLE transactions_real AS
                SELECT date '2026-10-01' + i AS order_time, outlet, 500000 + 1000*i AS total_sales
                FROM generate_series(0, 36) i
                CROSS JOIN (VALUES ('Pizza Fuzta Karah'), ('Pizza Fuzta Medokan')) branches(outlet)
            """)
            )
        history = get_daily_sales_history(end_date="2026-10-30")
        self.assertEqual(len(history), 60)
        result, _ = forecast_omzet(history, end_date="2026-10-30")
        self.assertEqual(
            result.groupby("outlet").size().to_dict(),
            {"Pizza Fuzta Karah": 7, "Pizza Fuzta Medokan": 7},
        )
        self.assertTrue(result["forecast_total_sales"].ge(0).all())
        with self.assertRaises(ValueError):
            forecast_omzet(history, outlet="unknown")
