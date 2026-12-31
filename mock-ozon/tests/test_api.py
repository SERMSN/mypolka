from __future__ import annotations

import io
import json
import os
import sys
import tempfile
import threading
import unittest
import urllib.error
import urllib.request
import zipfile
from pathlib import Path
from datetime import timedelta

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

import db  # noqa: E402
import server  # noqa: E402


class MockOzonApiTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        os.environ["MOCK_OZON_QUIET"] = "1"
        cls.temp_dir = tempfile.TemporaryDirectory()
        cls.db_path = Path(cls.temp_dir.name) / "ozon.sqlite"
        db.seed_all_databases(cls.db_path)
        cls.httpd = server.MockHTTPServer(("127.0.0.1", 0), server.MockHandler, cls.db_path)
        cls.port = cls.httpd.server_address[1]
        cls.thread = threading.Thread(target=cls.httpd.serve_forever, daemon=True)
        cls.thread.start()
        status, _, token = cls.request(
            "POST",
            "/api/client/token",
            {
                "client_id": db.PERFORMANCE_CLIENT_ID,
                "client_secret": db.PERFORMANCE_CLIENT_SECRET,
                "grant_type": "client_credentials",
            },
            auth=False,
        )
        assert status == 200, token
        cls.performance_headers = {"Authorization": "Bearer " + token["access_token"]}

    @classmethod
    def tearDownClass(cls) -> None:
        cls.httpd.shutdown()
        cls.httpd.server_close()
        cls.thread.join(timeout=5)
        cls.temp_dir.cleanup()

    @classmethod
    def request(
        cls,
        method: str,
        path: str,
        body: dict | None = None,
        *,
        auth: bool = True,
        headers: dict[str, str] | None = None,
    ):
        request_headers = {"Content-Type": "application/json"}
        if auth:
            request_headers.update({"Client-Id": db.CLIENT_ID, "Api-Key": db.API_KEY})
        request_headers.update(headers or {})
        data = None if body is None else json.dumps(body).encode()
        request = urllib.request.Request(
            f"http://127.0.0.1:{cls.port}{path}",
            data=data,
            method=method,
            headers=request_headers,
        )
        try:
            with urllib.request.urlopen(request) as response:
                raw = response.read()
                content_type = response.headers.get("content-type", "")
                payload = json.loads(raw) if "json" in content_type else raw
                return response.status, dict(response.headers), payload
        except urllib.error.HTTPError as error:
            raw = error.read()
            content_type = error.headers.get("content-type", "")
            payload = json.loads(raw) if "json" in content_type else raw
            error.close()
            return error.code, dict(error.headers), payload

    def seller(self, path: str, body: dict | None = None, **kwargs):
        return self.request("POST", path, body or {}, **kwargs)

    def test_health_roles_seller_info_and_auth(self) -> None:
        status, _, health = self.request("GET", "/__mock/health", auth=False)
        self.assertEqual(status, 200)
        self.assertEqual(health["status"], "ok")
        self.assertGreater(health["products"], 0)
        self.assertGreater(health["postings"], 0)
        self.assertEqual(
            {store["name"] for store in health["stores"]},
            {"Nordic Home Mock", "AutoDrive Mock", "Хозтовары"},
        )

        status, _, roles = self.seller("/v1/roles")
        self.assertEqual(status, 200)
        self.assertIn("/v3/product/list", roles["roles"][0]["methods"])

        status, _, info = self.seller("/v1/seller/info")
        self.assertEqual(status, 200)
        self.assertEqual(info["company"]["currency"], db.CURRENCY)
        self.assertEqual(info["subscription"]["type"], "PREMIUM_PRO")

        status, _, error = self.seller("/v1/roles", headers={"Api-Key": "wrong"})
        self.assertEqual(status, 401)
        self.assertEqual(error["code"], 16)

    def test_second_automotive_store_uses_its_own_credentials_and_data(self) -> None:
        auto_profile = db.STORE_PROFILES[1]
        auto_headers = {
            "Client-Id": auto_profile["client_id"],
            "Api-Key": auto_profile["api_key"],
        }

        status, _, page = self.seller(
            "/v3/product/list",
            {"limit": 100},
            headers=auto_headers,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(page["result"]["items"]), 40)
        self.assertTrue(all(item["offer_id"].startswith("AUTO-") for item in page["result"]["items"]))

        status, _, info = self.seller("/v1/seller/info", {}, headers=auto_headers)
        self.assertEqual(status, 200)
        self.assertEqual(info["company"]["legal_name"], "AutoDrive Mock LLC")

        status, _, postings = self.seller(
            "/v4/posting/fbs/list",
            {"filter": {"since": "2026-10-01T00:00:00Z", "to": "2026-10-02T00:00:00Z"}, "limit": 100},
            headers=auto_headers,
        )
        self.assertEqual(status, 200)
        self.assertTrue(postings["postings"])

        status, _, before = self.seller(
            "/v4/posting/fbs/list",
            {"filter": {"since": "2026-09-01T00:00:00Z", "to": "2026-09-30T23:59:59Z"}, "limit": 100},
            headers=auto_headers,
        )
        self.assertEqual(status, 200)
        self.assertEqual(before["postings"], [])

        status, _, returns = self.seller("/v1/returns/list", {"limit": 100}, headers=auto_headers)
        self.assertEqual(status, 200)
        self.assertEqual(len(returns["returns"]), 15)

        status, _, reviews = self.seller("/v2/review/list", {"limit": 100}, headers=auto_headers)
        self.assertEqual(status, 200)
        self.assertGreater(len(reviews["reviews"]), 0)

        status, _, token = self.request(
            "POST",
            "/api/client/token",
            {
                "client_id": auto_profile["performance_client_id"],
                "client_secret": auto_profile["performance_client_secret"],
                "grant_type": "client_credentials",
            },
            auth=False,
        )
        self.assertEqual(status, 200)
        auto_performance_headers = {"Authorization": "Bearer " + token["access_token"]}
        status, _, campaigns = self.request(
            "GET",
            "/api/client/campaign",
            auth=False,
            headers=auto_performance_headers,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(campaigns["list"]), 4)
        self.assertTrue(all("AutoDrive" in campaign["title"] for campaign in campaigns["list"]))

        status, _, submitted = self.request(
            "POST",
            "/api/client/statistics",
            {
                "campaigns": ["920001"],
                "dateFrom": "2026-09-01",
                "dateTo": "2026-09-30",
                "groupBy": "DATE",
            },
            auth=False,
            headers=auto_performance_headers,
        )
        self.assertEqual(status, 200)
        status, _, empty_report = self.request(
            "GET",
            f"/api/client/statistics/report?UUID={submitted['UUID']}",
            auth=False,
            headers=auto_performance_headers,
        )
        self.assertEqual(status, 200)
        empty_report_text = empty_report.decode("utf-8-sig")
        self.assertIn("Дата", empty_report_text)
        self.assertNotIn("Итого", empty_report_text)

    def test_products_prices_stocks_and_categories(self) -> None:
        status, _, page = self.seller("/v3/product/list", {"limit": 2})
        self.assertEqual(status, 200)
        self.assertEqual(len(page["result"]["items"]), 2)
        self.assertTrue(page["result"]["last_id"])

        status, _, page_two = self.seller("/v3/product/list", {"limit": 2, "last_id": page["result"]["last_id"]})
        self.assertEqual(status, 200)
        first_ids = {item["product_id"] for item in page["result"]["items"]}
        second_ids = {item["product_id"] for item in page_two["result"]["items"]}
        self.assertFalse(first_ids & second_ids)

        status, _, info = self.seller("/v3/product/info/list", {"product_id": [100001, 100002]})
        self.assertEqual(status, 200)
        self.assertEqual(len(info["items"]), 2)
        self.assertEqual(info["items"][0]["offer_id"], "AUD-PRO")

        status, _, prices = self.seller("/v5/product/info/prices", {"filter": {"visibility": "ALL"}, "limit": 1})
        self.assertEqual(status, 200)
        self.assertEqual(len(prices["items"]), 1)
        self.assertGreater(prices["items"][0]["price"]["price"], 0)

        status, _, stocks = self.seller("/v4/product/info/stocks", {"filter": {"visibility": "ALL"}, "limit": 1000})
        self.assertEqual(status, 200)
        self.assertEqual(len(stocks["items"]), 100)
        self.assertTrue(any(stock["type"] == "fbs" for stock in stocks["items"][0]["stocks"]))

        status, _, fbs_stocks = self.seller("/v2/product/info/stocks-by-warehouse/fbs", {"limit": 1000})
        self.assertEqual(status, 200)
        self.assertTrue(fbs_stocks["products"][0]["free_stock"] >= 0)

        status, _, fbo_stocks = self.seller("/v1/product/info/stocks-by-warehouse/fbo", {"limit": 1000})
        self.assertEqual(status, 200)
        self.assertIn("warehouse_name", fbo_stocks["products"][0])

        status, _, analytics = self.seller("/v1/analytics/stocks", {"warehouse_ids": [101]})
        self.assertEqual(status, 200)
        self.assertTrue(analytics["items"])
        self.assertIn("transit_stock_count", analytics["items"][0])

        status, _, turnover = self.seller("/v1/analytics/turnover/stocks", {})
        self.assertEqual(status, 200)
        self.assertEqual(len(turnover["items"]), 100)

        status, _, tree = self.seller("/v1/description-category/tree", {})
        self.assertEqual(status, 200)
        self.assertEqual(len(tree["result"]), 6)

        status, _, attrs = self.seller(
            "/v1/description-category/attribute",
            {"description_category_id": 17028922, "type_id": 91565},
        )
        self.assertEqual(status, 200)
        self.assertTrue(any(attribute["id"] == 85 for attribute in attrs["result"]))

        status, _, attributes = self.seller("/v4/product/info/attributes", {"filter": {"product_id": [100001]}})
        self.assertEqual(status, 200)
        self.assertEqual(attributes["result"][0]["offer_id"], "AUD-PRO")

        status, _, description = self.seller("/v1/product/info/description", {"offer_id": "AUD-PRO"})
        self.assertEqual(status, 200)
        self.assertIn("description", description["result"])

        status, _, rating = self.seller("/v1/product/rating-by-sku", {"skus": [500001]})
        self.assertEqual(status, 200)
        self.assertEqual(rating["products"][0]["sku"], 500001)

        status, _, pictures = self.seller("/v2/product/pictures/info", {"product_id": [100001, 100010]})
        self.assertEqual(status, 200)
        self.assertEqual(len(pictures["items"]), 2)

        status, _, warehouses = self.seller("/v2/warehouse/list", {})
        self.assertEqual(status, 200)
        self.assertIn("warehouses", warehouses)

        status, _, ozon_warehouses = self.seller("/v1/warehouse/ozon/list", {})
        self.assertEqual(status, 200)
        self.assertIn("warehouses", ozon_warehouses)

    def test_fbs_and_fbo_postings(self) -> None:
        status, _, fbs = self.seller(
            "/v4/posting/fbs/list",
            {
                "filter": {"statuses": ["delivered"]},
                "limit": 2,
                "with": {"financial_data": True, "analytics_data": True},
            },
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(fbs["postings"]), 2)
        posting = fbs["postings"][0]
        self.assertIn("financial_data", posting)
        self.assertIn("analytics_data", posting)
        self.assertIn("products", posting)

        status, _, fbs_detail = self.seller(
            "/v3/posting/fbs/get",
            {"posting_number": posting["posting_number"], "with": {"financial_data": True}},
        )
        self.assertEqual(status, 200)
        self.assertEqual(fbs_detail["result"]["posting_number"], posting["posting_number"])

        status, _, fbo = self.seller(
            "/v3/posting/fbo/list",
            {"filter": {"statuses": ["delivered"]}, "limit": 1, "with": {"financial_data": True}},
        )
        self.assertEqual(status, 200)
        fbo_posting = fbo["postings"][0]
        self.assertIn("financial_data", fbo_posting)

        status, _, fbo_detail = self.seller(
            "/v2/posting/fbo/get",
            {"posting_number": fbo_posting["posting_number"], "with": {"financial_data": True}},
        )
        self.assertEqual(status, 200)
        self.assertNotIn("customer", fbo_detail["result"])

        status, _, plain = self.seller("/v4/posting/fbs/list", {"limit": 1})
        self.assertEqual(status, 200)
        self.assertNotIn("financial_data", plain["postings"][0])

        status, _, error = self.seller("/v3/posting/fbs/get", {"posting_number": "missing"})
        self.assertEqual(status, 404)

    def test_returns_and_finance(self) -> None:
        status, _, returns = self.seller("/v1/returns/list", {"limit": 10})
        self.assertEqual(status, 200)
        self.assertEqual(len(returns["returns"]), 10)

        status, _, filtered_returns = self.seller("/v1/returns/list", {"filter": {"return_schema": "FBS"}})
        self.assertEqual(status, 200)
        self.assertEqual({item["schema"] for item in filtered_returns["returns"]}, {"FBS"})

        status, _, types = self.seller("/v1/finance/accrual/types", {})
        self.assertEqual(status, 200)
        self.assertEqual(types["accrual_types"][0]["id"], 1)

        status, _, fbo = self.seller("/v3/posting/fbo/list", {"filter": {"statuses": ["delivered"]}, "limit": 1})
        posting = fbo["postings"][0]
        posting_number = posting["posting_number"]
        accrual_day = posting["in_process_at"][:10]

        status, _, by_day = self.seller("/v1/finance/accrual/by-day", {"date": accrual_day})
        self.assertEqual(status, 200)
        self.assertTrue(by_day["accruals"])

        status, _, postings = self.seller("/v1/finance/accrual/postings", {"posting_numbers": [posting_number]})
        self.assertEqual(status, 200)
        self.assertEqual(postings["posting_accruals"][0]["posting_number"], posting_number)
        self.assertTrue(postings["posting_accruals"][0]["accruals"])

        status, _, balance = self.seller("/v1/finance/balance", {})
        self.assertEqual(status, 200)
        self.assertIn("cashflows", balance)
        self.assertIn("total", balance)

        status, _, cash_flow = self.seller("/v1/finance/cash-flow-statement/list", {})
        self.assertEqual(status, 200)
        self.assertEqual(len(cash_flow["result"]["cash_flows"]), 1)

        status, _, realization = self.seller("/v2/finance/realization", {"month": 11, "year": 2026})
        self.assertEqual(status, 200)
        self.assertIn("rows", realization["result"])

        status, _, realization_posting = self.seller("/v1/finance/realization/posting", {"month": 11, "year": 2026})
        self.assertEqual(status, 200)
        self.assertIn("rows", realization_posting)

    def test_reviews(self) -> None:
        status, _, reviews = self.seller("/v2/review/list", {"limit": 5})
        self.assertEqual(status, 200)
        self.assertGreater(len(reviews["reviews"]), 0)
        review = reviews["reviews"][0]

        status, _, info = self.seller("/v2/review/info", {"review_id": review["id"]})
        self.assertEqual(status, 200)
        self.assertEqual(info["id"], review["id"])

        status, _, count = self.seller("/v2/review/count", {})
        self.assertEqual(status, 200)
        self.assertGreater(count["total"], 0)

        status, _, created = self.seller(
            "/v1/review/comment/create",
            {"review_id": review["id"], "text": "Спасибо за обратную связь!", "mark_review_as_processed": True},
        )
        self.assertEqual(status, 200)
        self.assertTrue(created["comment_id"])

        status, _, comments = self.seller("/v1/review/comment/list", {"review_id": review["id"], "limit": 20})
        self.assertEqual(status, 200)
        self.assertTrue(any(comment["id"] == created["comment_id"] for comment in comments["comments"]))

    def test_household_store_has_100_products_and_last_week_activity(self) -> None:
        profile = db.STORE_PROFILES[2]
        headers = {
            "Client-Id": profile["client_id"],
            "Api-Key": profile["api_key"],
        }

        status, _, page = self.seller("/v3/product/list", {"limit": 100}, headers=headers)
        self.assertEqual(status, 200)
        self.assertEqual(len(page["result"]["items"]), 100)
        self.assertTrue(all(item["offer_id"].startswith("HH-") for item in page["result"]["items"]))

        status, _, info = self.seller("/v1/seller/info", {}, headers=headers)
        self.assertEqual(status, 200)
        self.assertEqual(info["company"]["legal_name"], "Хозтовары")

        status, _, postings = self.seller(
            "/v4/posting/fbs/list",
            {
                "filter": {
                    "since": "2026-12-25T00:00:00Z",
                    "to": (db.utcnow() + timedelta(days=1)).strftime("%Y-%m-%dT%H:%M:%SZ"),
                },
                "limit": 100,
            },
            headers=headers,
        )
        self.assertEqual(status, 200)
        self.assertTrue(postings["postings"])

        status, _, returns = self.seller("/v1/returns/list", {"limit": 100}, headers=headers)
        self.assertEqual(status, 200)
        self.assertEqual(len(returns["returns"]), 8)

        status, _, reviews = self.seller("/v2/review/list", {"limit": 100}, headers=headers)
        self.assertEqual(status, 200)
        self.assertGreater(len(reviews["reviews"]), 0)

        status, _, token = self.request(
            "POST",
            "/api/client/token",
            {
                "client_id": profile["performance_client_id"],
                "client_secret": profile["performance_client_secret"],
                "grant_type": "client_credentials",
            },
            auth=False,
        )
        self.assertEqual(status, 200)
        performance_headers = {"Authorization": "Bearer " + token["access_token"]}
        status, _, campaigns = self.request(
            "GET",
            "/api/client/campaign",
            auth=False,
            headers=performance_headers,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(campaigns["list"]), 4)
        self.assertTrue(all("Хозтовары" in campaign["title"] for campaign in campaigns["list"]))

    def test_performance(self) -> None:
        status, _, campaigns = self.request("GET", "/api/client/campaign", auth=False, headers=self.performance_headers)
        self.assertEqual(status, 200)
        self.assertEqual(len(campaigns["list"]), 4)

        status, _, objects = self.request(
            "GET", "/api/client/campaign/900001/objects", auth=False, headers=self.performance_headers
        )
        self.assertEqual(status, 200)
        self.assertTrue(objects["list"])

        status, _, product_stats = self.request(
            "GET",
            "/api/client/statistics/campaign/product?dateFrom=2026-12-01&dateTo=2026-12-07",
            auth=False,
            headers=self.performance_headers,
        )
        self.assertEqual(status, 200)
        self.assertIn("ID кампании", product_stats.decode("utf-8-sig"))

        status, _, daily = self.request(
            "GET",
            "/api/client/statistics/daily?dateFrom=2026-12-01&dateTo=2026-12-03",
            auth=False,
            headers=self.performance_headers,
        )
        self.assertEqual(status, 200)
        self.assertIn("Дата", daily.decode("utf-8-sig"))

        status, _, submitted = self.request(
            "POST",
            "/api/client/statistics",
            {"campaigns": ["900001"], "dateFrom": "2026-12-01", "dateTo": "2026-12-07", "groupBy": "DATE"},
            auth=False,
            headers=self.performance_headers,
        )
        self.assertEqual(status, 200)
        report_uuid = submitted["UUID"]

        status, _, report_status = self.request(
            "GET", f"/api/client/statistics/{report_uuid}", auth=False, headers=self.performance_headers
        )
        self.assertEqual(status, 200)
        self.assertEqual(report_status["state"], "OK")

        status, _, report = self.request(
            "GET", f"/api/client/statistics/report?UUID={report_uuid}", auth=False, headers=self.performance_headers
        )
        self.assertEqual(status, 200)
        self.assertIn("Показы", report.decode("utf-8-sig"))

        status, _, many = self.request(
            "POST",
            "/api/client/statistics",
            {"campaigns": ["900001", "900002"], "dateFrom": "2026-12-01", "dateTo": "2026-12-07", "groupBy": "DATE"},
            auth=False,
            headers=self.performance_headers,
        )
        self.assertEqual(status, 200)
        status, _, archive = self.request(
            "GET", f"/api/client/statistics/report?UUID={many['UUID']}", auth=False, headers=self.performance_headers
        )
        self.assertEqual(status, 200)
        with zipfile.ZipFile(io.BytesIO(archive)) as zipped:
            self.assertEqual(set(zipped.namelist()), {"900001.csv", "900002.csv"})

        status, _, too_long = self.request(
            "POST",
            "/api/client/statistics",
            {"campaigns": ["900001"], "dateFrom": "2026-01-01", "dateTo": "2026-12-01"},
            auth=False,
            headers=self.performance_headers,
        )
        self.assertEqual(status, 400)

        status, _, unauthorized = self.request(
            "GET", "/api/client/campaign", auth=False, headers={"Authorization": "Bearer wrong"}
        )
        self.assertEqual(status, 401)

    def test_error_injection(self) -> None:
        status, headers, error = self.seller(
            "/v1/seller/info",
            headers={"X-Mock-Error": "429:TOO_MANY_REQUESTS"},
        )
        self.assertEqual(status, 429)
        self.assertEqual(error["message"], "TOO_MANY_REQUESTS")
        self.assertEqual(headers.get("Retry-After"), "1")


if __name__ == "__main__":
    unittest.main()
