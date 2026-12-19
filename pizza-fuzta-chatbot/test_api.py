"""Offline HTTP tests with generated keys and the two shipped forecast models."""

import os
import secrets
import unittest
from unittest.mock import patch

from fastapi.testclient import TestClient

keys = {
    name: secrets.token_hex(32)
    for name in ("CHATBOT_API_KEY", "CHATBOT_OWNER_KEY", "CHATBOT_TELEGRAM_KEY")
}
with patch.dict(os.environ, keys):
    from app.api import app

client = TestClient(app)
owner = {"X-API-Key": keys["CHATBOT_OWNER_KEY"]}
customer = {"X-API-Key": keys["CHATBOT_API_KEY"]}


class ChatTest(unittest.TestCase):
    def test_access_and_real_responses(self):
        question = {"message": "Berapa cabang?"}
        self.assertEqual(client.post("/chat", json=question).status_code, 401)
        self.assertEqual(
            client.post(
                "/chat", headers=customer, json={**question, "role": "admin"}
            ).status_code,
            422,
        )
        self.assertEqual(
            client.get("/telegram/profile/1", headers=customer).status_code, 401
        )
        for headers in (customer, owner):
            result = client.post("/chat", headers=headers, json=question).json()
            self.assertTrue(result["success"])
            self.assertIn("Medokan", result["response"])
        for headers, allowed in ((owner, True), (customer, False)):
            result = client.post(
                "/chat", headers=headers, json={"message": "Tampilkan dashboard"}
            ).json()
            self.assertEqual("https://" in result["response"], allowed)

    def test_telegram_credentials_and_roles_are_separate(self):
        telegram = {"X-API-Key": keys["CHATBOT_TELEGRAM_KEY"]}
        self.assertEqual(
            client.post(
                "/chat", headers=telegram, json={"message": "test"}
            ).status_code,
            401,
        )
        with patch("app.api.CASHIER_IDS", {"123"}), patch("app.api.ADMIN_IDS", {"456"}):
            for uid, role in (
                ("123", "cashier"),
                ("456", "admin"),
                ("789", "customer"),
            ):
                response = client.post(
                    "/telegram/chat",
                    headers=telegram,
                    json={"telegram_user_id": uid, "message": "Tampilkan dashboard"},
                ).json()
                self.assertEqual(response["role"], role)
                self.assertEqual(response["success"], role == "admin")

    def test_forecast(self):
        data = {
            "outlet": "Pizza Fuzta Karah",
            "through": "2026-12-30",
            "sales": [500000 + i * 3000 for i in range(30)],
        }
        self.assertEqual(
            client.post("/forecast", headers=customer, json=data).status_code, 403
        )
        for invalid in ({"sales": [1]}, {"sales": [-1] * 30}, {"outlet": "Unknown"}):
            self.assertEqual(
                client.post(
                    "/forecast", headers=owner, json={**data, **invalid}
                ).status_code,
                422,
            )
        for branch in ("Karah", "Medokan"):
            data["outlet"] = "Pizza Fuzta " + branch
            response = client.post("/forecast", headers=owner, json=data)
            self.assertEqual(response.status_code, 200)
            days = response.json()["days"]
            self.assertEqual(len(days), 7)
            self.assertEqual(days[0]["date"], "2026-12-31")
            self.assertEqual(days[-1]["date"], "2027-01-06")
            self.assertTrue(
                all(type(day["idr"]) is int and day["idr"] >= 0 for day in days)
            )
