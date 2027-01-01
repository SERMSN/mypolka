from __future__ import annotations

import json
import os
import sys
import tempfile
import threading
import unittest
import urllib.error
import urllib.request
from datetime import datetime, timedelta
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

import db  # noqa: E402
import server  # noqa: E402

COMMON_HOST = "common-api.wb-mock.test"
CONTENT_HOST = "content-api.wb-mock.test"
FINANCE_HOST = "finance-api.wb-mock.test"
MARKETPLACE_HOST = "marketplace-api.wb-mock.test"
STATISTICS_HOST = "statistics-api.wb-mock.test"
ANALYTICS_HOST = "seller-analytics-api.wb-mock.test"
RETURNS_HOST = "returns-api.wb-mock.test"
ADVERT_HOST = "advert-api.wb-mock.test"
FEEDBACKS_HOST = "feedbacks-api.wb-mock.test"


class MockWBApiTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        os.environ["MOCK_WB_QUIET"] = "1"
        cls.temp_dir = tempfile.TemporaryDirectory()
        cls.db_path = Path(cls.temp_dir.name) / "wb.sqlite"
        db.seed_database(cls.db_path, force=True)
        cls.httpd = server.MockWBHTTPServer(("127.0.0.1", 0), server.MockWBHandler, cls.db_path)
        cls.port = cls.httpd.server_address[1]
        cls.thread = threading.Thread(target=cls.httpd.serve_forever, daemon=True)
        cls.thread.start()
        tokens = {item["key"]: item["token"] for item in db.show_tokens(cls.db_path)}
        cls.home_token = tokens["personal"]
        cls.limited_token = tokens["limited_base"]
        cls.expired_token = tokens["limited_expired"]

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
        *,
        host: str,
        token: str | None = None,
        body: dict | None = None,
    ):
        headers = {"Host": host, "Content-Type": "application/json"}
        if token is not None:
            headers["Authorization"] = token
        data = None if body is None else json.dumps(body).encode()
        request = urllib.request.Request(
            f"http://127.0.0.1:{cls.port}{path}",
            data=data,
            method=method,
            headers=headers,
        )
        try:
            with urllib.request.urlopen(request) as response:
                raw = response.read()
                content_type = response.headers.get("content-type", "")
                if raw and "json" in content_type:
                    payload = json.loads(raw)
                elif raw:
                    payload = raw
                else:
                    payload = None
                return response.status, dict(response.headers), payload
        except urllib.error.HTTPError as error:
            raw = error.read()
            content_type = error.headers.get("content-type", "")
            payload = json.loads(raw) if "json" in content_type else raw
            status = error.code
            error_headers = dict(error.headers)
            error.close()
            return status, error_headers, payload

    def test_health_lists_profiles_tokens_hosts_and_stage_four_activity(self) -> None:
        status, _, health = self.request("GET", "/__mock/health", host="mock-wb")
        self.assertEqual(status, 200)
        self.assertEqual(health["service"], "mock-wb")
        self.assertEqual(health["stage"], 4)
        self.assertEqual({store["name"] for store in health["stores"]}, {"WB Home Mock", "WB Limited Mock"})
        self.assertEqual(
            {host["host"] for host in health["hosts"]},
            set(server.HOSTS),
        )
        self.assertEqual(health["totals"]["products"], 100)
        self.assertEqual(health["totals"]["prices"], 100)
        self.assertEqual(health["totals"]["warehouses"], 5)
        self.assertEqual(health["totals"]["stocks"], 500)
        self.assertEqual(health["totals"]["stock_history"], 3500)
        self.assertGreater(health["totals"]["orders"], 0)
        self.assertGreater(health["totals"]["order_feed"], 0)
        self.assertGreater(health["totals"]["finance_reports"], 0)
        self.assertGreater(health["totals"]["finance_details"], 0)
        self.assertEqual(health["totals"]["finance_balance"], 1)
        self.assertGreater(health["totals"]["return_claims"], 0)
        self.assertEqual(health["totals"]["promotion_balances"], 1)
        self.assertEqual(health["totals"]["campaigns"], 4)
        self.assertGreater(health["totals"]["ad_stats"], 0)
        self.assertEqual(health["totals"]["feedbacks"], 200)
        self.assertEqual(health["totals"]["item_ratings"], 100)
        self.assertEqual(health["totals"]["seller_ratings"], 1)
        home = next(store for store in health["stores"] if store["key"] == "home")
        self.assertEqual(home["tokens"][0]["key"], "personal")
        self.assertFalse(home["tokens"][0]["expired"])
        self.assertEqual(home["counts"]["products"], 100)
        self.assertEqual(home["counts"]["prices"], 100)
        self.assertEqual(home["counts"]["warehouses"], 5)
        self.assertEqual(home["counts"]["stocks"], 500)
        self.assertEqual(home["counts"]["stock_history"], 3500)
        self.assertGreater(home["counts"]["orders"], 0)
        self.assertGreater(home["counts"]["order_feed"], 0)
        self.assertGreater(home["counts"]["finance_details"], 0)
        self.assertGreater(home["counts"]["return_claims"], 0)
        self.assertEqual(home["counts"]["campaigns"], 4)
        self.assertGreater(home["counts"]["ad_stats"], 0)
        self.assertEqual(home["counts"]["feedbacks"], 200)
        self.assertEqual(home["counts"]["item_ratings"], 100)
        self.assertEqual(home["counts"]["seller_ratings"], 1)
        limited = next(store for store in health["stores"] if store["key"] == "limited")
        self.assertEqual({token["key"] for token in limited["tokens"]}, {"limited_base", "limited_expired"})
        self.assertTrue(next(token for token in limited["tokens"] if token["key"] == "limited_expired")["expired"])
        self.assertEqual(limited["counts"]["products"], 0)
        self.assertEqual(limited["counts"]["orders"], 0)
        self.assertEqual(limited["counts"]["order_feed"], 0)
        self.assertEqual(limited["counts"]["campaigns"], 0)
        self.assertEqual(limited["counts"]["ad_stats"], 0)
        self.assertEqual(limited["counts"]["feedbacks"], 0)
        self.assertEqual(limited["counts"]["item_ratings"], 0)
        self.assertEqual(limited["counts"]["seller_ratings"], 0)

    def test_root_describes_the_service(self) -> None:
        status, _, root = self.request("GET", "/", host="mock-wb")
        self.assertEqual(status, 200)
        self.assertEqual(root["service"], "mock-wb")
        self.assertEqual(root["stage"], 4)
        self.assertIn("common-api.wb-mock.test", {host["host"] for host in root["hosts"]})

    def test_general_endpoints_use_seller_jwt(self) -> None:
        status, _, info = self.request(
            "GET",
            "/api/v1/seller-info",
            host=COMMON_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(info["name"], "WB Home Mock")
        self.assertEqual(info["sid"], "11111111-1111-4111-8111-111111111111")
        self.assertEqual(info["tin"], "7700000001")
        self.assertEqual(info["country"], "ru")

        status, _, ping = self.request("GET", "/ping", host=COMMON_HOST, token=self.home_token)
        self.assertEqual(status, 200)
        self.assertEqual(ping["Status"], "OK")
        self.assertIn("TS", ping)

        status, _, limited_info = self.request(
            "GET",
            "/api/v1/seller-info",
            host=COMMON_HOST,
            token=self.limited_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(limited_info["sid"], "22222222-2222-4222-8222-222222222222")

    def test_ping_applies_the_host_category_scope(self) -> None:
        status, _, payload = self.request("GET", "/ping", host=CONTENT_HOST, token=self.limited_token)
        self.assertEqual(status, 200)
        self.assertEqual(payload["Status"], "OK")

        status, _, payload = self.request("GET", "/ping", host=MARKETPLACE_HOST, token=self.limited_token)
        self.assertEqual(status, 200)
        self.assertEqual(payload["Status"], "OK")

        status, _, payload = self.request("GET", "/ping", host=FINANCE_HOST, token=self.limited_token)
        self.assertEqual(status, 403)
        self.assertEqual(payload["detail"], "scope is not allowed for this resource")

        status, _, payload = self.request("GET", "/ping", host=STATISTICS_HOST, token=self.limited_token)
        self.assertEqual(status, 403)
        self.assertEqual(payload["detail"], "scope is not allowed for this resource")

        status, _, payload = self.request("GET", "/ping", host=FINANCE_HOST, token=self.home_token)
        self.assertEqual(status, 200)
        self.assertEqual(payload["Status"], "OK")

        status, _, payload = self.request("GET", "/ping", host=STATISTICS_HOST, token=self.home_token)
        self.assertEqual(status, 200)
        self.assertEqual(payload["Status"], "OK")

    def test_missing_invalid_and_expired_tokens_are_rejected(self) -> None:
        status, _, payload = self.request("GET", "/api/v1/seller-info", host=COMMON_HOST)
        self.assertEqual(status, 401)
        self.assertEqual(payload["title"], "Unauthorized")

        status, _, payload = self.request(
            "GET",
            "/api/v1/seller-info",
            host=COMMON_HOST,
            token="not-a-token",
        )
        self.assertEqual(status, 401)

        status, _, payload = self.request(
            "GET",
            "/api/v1/seller-info",
            host=COMMON_HOST,
            token=self.expired_token,
        )
        self.assertEqual(status, 401)

        status, _, payload = self.request(
            "GET",
            "/api/v1/seller-info",
            host=COMMON_HOST,
            token="Bearer " + self.home_token,
        )
        self.assertEqual(status, 401)

    def test_hosts_and_paths_are_enforced(self) -> None:
        status, _, payload = self.request(
            "GET",
            "/api/v1/seller-info",
            host=CONTENT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 404)

        status, _, payload = self.request(
            "GET",
            "/api/v1/seller-info",
            host="unknown.wb-mock.test",
            token=self.home_token,
        )
        self.assertEqual(status, 404)

        status, _, payload = self.request("POST", "/ping", host=COMMON_HOST, token=self.home_token)
        self.assertEqual(status, 405)

        status, _, payload = self.request("GET", "/api/v1/unknown", host=COMMON_HOST, token=self.home_token)
        self.assertEqual(status, 404)

    def test_jwt_claims_match_the_wb_token_model(self) -> None:
        payload = db.jwt_decode(self.home_token)
        self.assertIsNotNone(payload)
        assert payload is not None
        self.assertEqual(payload["acc"], 3)
        self.assertEqual(payload["for"], "self")
        self.assertEqual(payload["sid"], "11111111-1111-4111-8111-111111111111")
        self.assertEqual(payload["c"], "ru")
        self.assertFalse(payload["t"])
        self.assertGreater(payload["exp"], int(db.utcnow().timestamp()))
        for category in ["content", "analytics", "prices", "marketplace", "promotion", "finance"]:
            self.assertTrue(payload["s"] & (1 << db.CATEGORY_BITS[category]))
        self.assertFalse(payload["s"] & (1 << db.READ_ONLY_BIT))

        limited = db.jwt_decode(self.limited_token)
        self.assertIsNotNone(limited)
        assert limited is not None
        self.assertEqual(limited["acc"], 1)
        self.assertNotIn("for", limited)
        self.assertTrue(limited["s"] & (1 << db.READ_ONLY_BIT))
        self.assertFalse(limited["s"] & (1 << db.CATEGORY_BITS["finance"]))

        self.assertIsNone(db.jwt_decode(self.expired_token))
        self.assertIsNone(db.jwt_decode(self.home_token + "tampered"))

    def test_read_only_and_limited_profiles_are_isolated(self) -> None:
        status, _, home = self.request(
            "GET",
            "/api/v1/seller-info",
            host=COMMON_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(home["name"], "WB Home Mock")

        status, _, limited = self.request(
            "GET",
            "/api/v1/seller-info",
            host=COMMON_HOST,
            token=self.limited_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(limited["name"], "WB Limited Mock")
        self.assertNotEqual(home["sid"], limited["sid"])

    def test_cards_list_pagination_filters_and_card_shape(self) -> None:
        status, _, first = self.request(
            "POST",
            "/content/v2/get/cards/list",
            host=CONTENT_HOST,
            token=self.home_token,
            body={"settings": {"cursor": {"limit": 10}}},
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(first["cards"]), 10)
        self.assertEqual(first["cursor"]["total"], 10)
        self.assertEqual(first["cursor"]["nmID"], first["cards"][-1]["nmID"])
        card = first["cards"][0]
        self.assertEqual(card["subjectName"], "Средства для мытья полов")
        self.assertEqual(card["brand"], "CleanHome")
        self.assertEqual(len(card["photos"]), 3)
        self.assertEqual(len(card["sizes"]), 1)
        self.assertEqual(len(card["characteristics"]), 3)
        self.assertIn("chrtID", card["sizes"][0])

        collected = []
        cursor = None
        while True:
            payload = {"settings": {"cursor": {"limit": 10}}}
            if cursor is not None:
                payload["settings"]["cursor"].update(cursor)
            status, _, page = self.request(
                "POST",
                "/content/v2/get/cards/list",
                host=CONTENT_HOST,
                token=self.home_token,
                body=payload,
            )
            self.assertEqual(status, 200)
            if not page["cards"]:
                break
            collected.extend(page["cards"])
            cursor = {
                "updatedAt": page["cursor"]["updatedAt"],
                "nmID": page["cursor"]["nmID"],
            }
            if len(page["cards"]) < 10:
                break
        self.assertEqual(len(collected), 100)
        self.assertEqual(len({item["nmID"] for item in collected}), 100)

        status, _, search = self.request(
            "POST",
            "/content/v2/get/cards/list",
            host=CONTENT_HOST,
            token=self.home_token,
            body={"settings": {"cursor": {"limit": 100}, "filter": {"textSearch": "Швабра"}}},
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(search["cards"]), 5)

        status, _, subject = self.request(
            "POST",
            "/content/v2/get/cards/list",
            host=CONTENT_HOST,
            token=self.home_token,
            body={"settings": {"cursor": {"limit": 100}, "filter": {"objectIDs": [28028936]}}},
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(subject["cards"]), 5)

        status, _, brand = self.request(
            "POST",
            "/content/v2/get/cards/list",
            host=CONTENT_HOST,
            token=self.home_token,
            body={"settings": {"cursor": {"limit": 100}, "filter": {"brands": ["CleanHome"]}}},
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(brand["cards"]), 15)

        status, _, no_photo = self.request(
            "POST",
            "/content/v2/get/cards/list",
            host=CONTENT_HOST,
            token=self.home_token,
            body={"settings": {"cursor": {"limit": 100}, "filter": {"withPhoto": 2}}},
        )
        self.assertEqual(status, 200)
        self.assertEqual(no_photo["cards"], [])

    def test_content_categories_characteristics_and_brands(self) -> None:
        status, _, parents = self.request(
            "GET",
            "/content/v2/object/parent/all",
            host=CONTENT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(parents["data"]), 5)
        self.assertEqual(parents["data"][0]["name"], "Уборка")
        self.assertTrue(parents["data"][0]["isVisible"])

        status, _, subjects = self.request(
            "GET",
            "/content/v2/object/all?limit=100",
            host=CONTENT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(subjects["data"]), 20)
        self.assertEqual(subjects["data"][0]["subjectID"], 28028921)
        self.assertEqual(subjects["data"][0]["parentName"], "Уборка")

        status, _, chars = self.request(
            "GET",
            "/content/v2/object/charcs/28028921",
            host=CONTENT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(chars["data"]), 3)
        self.assertEqual(chars["data"][0]["name"], "Назначение")
        self.assertEqual(chars["data"][0]["subjectName"], "Средства для мытья полов")

        status, _, brands = self.request(
            "GET",
            "/api/content/v1/brands?subjectId=28028921",
            host=CONTENT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(brands["brands"][0]["name"], "CleanHome")
        self.assertEqual(brands["total"], 1)

        status, _, error = self.request(
            "GET",
            "/api/content/v1/brands",
            host=CONTENT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 400)
        self.assertEqual(error["title"], "Bad Request")

    def test_prices_filter_by_nm_list_and_size(self) -> None:
        status, _, page = self.request(
            "GET",
            "/api/v2/list/goods/filter?limit=5&offset=0",
            host="discounts-prices-api.wb-mock.test",
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(page["data"]["listGoods"]), 5)
        goods = page["data"]["listGoods"][0]
        self.assertEqual(goods["nmID"], 200001)
        self.assertEqual(goods["sizes"][0]["sizeID"], 700001)
        self.assertEqual(goods["sizes"][0]["price"], 483)
        self.assertEqual(goods["discount"], 20)
        self.assertEqual(goods["clubDiscount"], 5)

        status, _, all_goods = self.request(
            "GET",
            "/api/v2/list/goods/filter?limit=1000",
            host="discounts-prices-api.wb-mock.test",
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(all_goods["data"]["listGoods"]), 100)

        status, _, filtered = self.request(
            "GET",
            "/api/v2/list/goods/filter?limit=5&filterNmID=200001",
            host="discounts-prices-api.wb-mock.test",
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(filtered["data"]["listGoods"]), 1)

        status, _, by_ids = self.request(
            "POST",
            "/api/v2/list/goods/filter",
            host="discounts-prices-api.wb-mock.test",
            token=self.home_token,
            body={"nmList": [200001, 200002]},
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(by_ids["data"]["listGoods"]), 2)

        status, _, sizes = self.request(
            "GET",
            "/api/v2/list/goods/size/nm?nmID=200001",
            host="discounts-prices-api.wb-mock.test",
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(sizes["data"]["listGoods"][0]["sizeID"], 700001)
        self.assertEqual(sizes["data"]["listGoods"][0]["techSizeName"], "1 л")

        status, _, error = self.request(
            "POST",
            "/api/v2/list/goods/filter",
            host="discounts-prices-api.wb-mock.test",
            token=self.home_token,
            body={},
        )
        self.assertEqual(status, 400)
        self.assertEqual(error["title"], "Bad Request")

    def test_fbs_warehouses_and_stocks(self) -> None:
        status, _, warehouses = self.request(
            "GET",
            "/api/v3/warehouses",
            host=MARKETPLACE_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(warehouses), 2)
        self.assertEqual(warehouses[0]["id"], 100001)
        self.assertEqual(warehouses[0]["name"], "Склад продавца Москва")

        status, _, offices = self.request(
            "GET",
            "/api/v3/offices",
            host=MARKETPLACE_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(offices), 3)

        status, _, stocks = self.request(
            "POST",
            "/api/v3/stocks/100001",
            host=MARKETPLACE_HOST,
            token=self.home_token,
            body={"chrtIds": [700001, 700002]},
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(stocks["stocks"]), 2)
        self.assertEqual(stocks["stocks"][0]["chrtId"], 700001)
        self.assertIsInstance(stocks["stocks"][0]["amount"], int)

        status, _, error = self.request(
            "POST",
            "/api/v3/stocks/999999",
            host=MARKETPLACE_HOST,
            token=self.home_token,
            body={"chrtIds": [700001]},
        )
        self.assertEqual(status, 404)
        self.assertEqual(error["title"], "Not Found")

        status, _, error = self.request(
            "POST",
            "/api/v3/stocks/100001",
            host=MARKETPLACE_HOST,
            token=self.home_token,
            body={},
        )
        self.assertEqual(status, 400)

    def test_fbo_stock_reports(self) -> None:
        status, _, report = self.request(
            "POST",
            "/api/analytics/v1/stocks-report/wb-warehouses",
            host="seller-analytics-api.wb-mock.test",
            token=self.home_token,
            body={},
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(report["data"]["items"]), 300)
        item = report["data"]["items"][0]
        for key in [
            "nmId",
            "chrtId",
            "warehouseId",
            "warehouseName",
            "regionName",
            "countryName",
            "cargoType",
            "quantity",
            "inWayToClient",
            "inWayFromClient",
        ]:
            self.assertIn(key, item)
        self.assertLess(item["warehouseId"], 0)

        status, _, filtered = self.request(
            "POST",
            "/api/analytics/v1/stocks-report/wb-warehouses",
            host="seller-analytics-api.wb-mock.test",
            token=self.home_token,
            body={"nmIds": [200001]},
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(filtered["data"]["items"]), 3)

        status, _, limited = self.request(
            "POST",
            "/api/analytics/v1/stocks-report/wb-warehouses",
            host="seller-analytics-api.wb-mock.test",
            token=self.limited_token,
            body={},
        )
        self.assertEqual(status, 403)

        status, _, seller = self.request(
            "POST",
            "/api/analytics/v1/stocks-report/seller-warehouses",
            host="seller-analytics-api.wb-mock.test",
            token=self.home_token,
            body={},
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(seller["data"]["items"]), 200)
        self.assertIn("quantity", seller["data"]["items"][0])

    def test_limited_profile_has_empty_stage_two_data(self) -> None:
        status, _, page = self.request(
            "POST",
            "/content/v2/get/cards/list",
            host=CONTENT_HOST,
            token=self.limited_token,
            body={"settings": {"cursor": {"limit": 100}}},
        )
        self.assertEqual(status, 200)
        self.assertEqual(page["cards"], [])

        status, _, warehouses = self.request(
            "GET",
            "/api/v3/warehouses",
            host=MARKETPLACE_HOST,
            token=self.limited_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(warehouses, [])


    def test_fbs_orders_new_list_and_status(self) -> None:
        status, _, new_orders = self.request(
            "GET",
            "/api/v3/orders/new",
            host=MARKETPLACE_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertGreater(len(new_orders["orders"]), 0)
        self.assertIn("id", new_orders["orders"][0])

        status, _, page = self.request(
            "GET",
            "/api/v3/orders?limit=5&next=0",
            host=MARKETPLACE_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(page["orders"]), 5)
        self.assertEqual(page["next"], 5)
        first_id = page["orders"][0]["id"]
        self.assertIn("chrtId", page["orders"][0])
        self.assertIn("orderUid", page["orders"][0])

        status, _, page_two = self.request(
            "GET",
            "/api/v3/orders?limit=5&next=5",
            host=MARKETPLACE_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(page_two["orders"]), 5)
        self.assertNotEqual(page["orders"][0]["id"], page_two["orders"][0]["id"])

        status, _, statuses = self.request(
            "POST",
            "/api/v3/orders/status",
            host=MARKETPLACE_HOST,
            token=self.home_token,
            body={"orders": [first_id]},
        )
        self.assertEqual(status, 200)
        self.assertEqual(statuses["orders"][0]["id"], first_id)
        self.assertIn("supplierStatus", statuses["orders"][0])
        self.assertIn("wbStatus", statuses["orders"][0])
        self.assertIn("isCancellable", statuses["orders"][0])

        status, _, error = self.request(
            "GET",
            "/api/v3/orders",
            host=MARKETPLACE_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 400)
        self.assertEqual(error["title"], "Bad Request")

    def test_order_feed_returns_no_future_timestamps(self) -> None:
        now = db.utcnow()
        start = (now - timedelta(days=31)).replace(microsecond=0)
        status, _, page = self.request(
            "POST",
            "/api/analytics/v1/order-feed",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "selectedPeriod": {"start": start.isoformat(), "end": now.isoformat()},
                "pagination": {"limit": 1000},
            },
        )
        self.assertEqual(status, 200)
        self.assertGreaterEqual(len(page["orders"]), 650)
        for order in page["orders"]:
            self.assertLessEqual(
                datetime.fromisoformat(order["createdAt"].replace("Z", "+00:00")),
                now,
            )
            self.assertLessEqual(
                datetime.fromisoformat(order["updatedAt"].replace("Z", "+00:00")),
                now,
            )

    def test_order_feed_window_filters_and_pagination(self) -> None:
        now = db.utcnow()
        start = (now - timedelta(days=7)).replace(microsecond=0)
        status, _, page = self.request(
            "POST",
            "/api/analytics/v1/order-feed",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "selectedPeriod": {"start": start.isoformat(), "end": now.isoformat()},
                "pagination": {"limit": 5},
            },
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(page["orders"]), 5)
        self.assertIn("snapshotTime", page)
        self.assertEqual(page["currency"], "RUB")
        order = page["orders"][0]
        for key in ["nmId", "chrtId", "srid", "createdAt", "updatedAt", "status", "warehouseName", "sellerPrice"]:
            self.assertIn(key, order)

        status, _, filtered = self.request(
            "POST",
            "/api/analytics/v1/order-feed",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "selectedPeriod": {"start": start.isoformat(), "end": now.isoformat()},
                "nmIds": [order["nmId"]],
                "pagination": {"limit": 100},
            },
        )
        self.assertEqual(status, 200)
        self.assertTrue(filtered["orders"])
        self.assertTrue(all(item["nmId"] == order["nmId"] for item in filtered["orders"]))

        status, _, filtered = self.request(
            "POST",
            "/api/analytics/v1/order-feed",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "selectedPeriod": {"start": start.isoformat(), "end": now.isoformat()},
                "subjectIds": [28028921],
                "pagination": {"limit": 100},
            },
        )
        self.assertEqual(status, 200)
        self.assertTrue(filtered["orders"])

        status, _, filtered = self.request(
            "POST",
            "/api/analytics/v1/order-feed",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "selectedPeriod": {"start": start.isoformat(), "end": now.isoformat()},
                "brandNames": ["CleanHome"],
                "pagination": {"limit": 100},
            },
        )
        self.assertEqual(status, 200)
        self.assertTrue(filtered["orders"])

        status, _, error = self.request(
            "POST",
            "/api/analytics/v1/order-feed",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={"selectedPeriod": {"start": (now - timedelta(days=40)).isoformat()}},
        )
        self.assertEqual(status, 400)

        status, _, error = self.request(
            "POST",
            "/api/analytics/v1/order-feed",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={},
        )
        self.assertEqual(status, 400)

    def test_finance_v1_reports_details_and_balance(self) -> None:
        now = db.utcnow()
        date_from = (now - timedelta(days=29)).date().isoformat()
        date_to = now.date().isoformat()
        status, _, reports = self.request(
            "POST",
            "/api/finance/v1/sales-reports/list",
            host=FINANCE_HOST,
            token=self.home_token,
            body={"dateFrom": date_from, "dateTo": date_to, "period": "daily"},
        )
        self.assertEqual(status, 200)
        self.assertTrue(reports)
        report = reports[0]
        self.assertIn("reportId", report)
        self.assertIn("forPaySum", report)
        self.assertEqual(report["currency"], "RUB")

        report_id = report["reportId"]
        status, _, details = self.request(
            "POST",
            f"/api/finance/v1/sales-reports/detailed/{report_id}",
            host=FINANCE_HOST,
            token=self.home_token,
            body={"limit": 2},
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(details), 2)
        detail = details[0]
        for key in ["rrdId", "srid", "orderUid", "nmId", "forPay", "saleDt", "docTypeName"]:
            self.assertIn(key, detail)
        second_rrd = details[-1]["rrdId"]
        status, _, more = self.request(
            "POST",
            f"/api/finance/v1/sales-reports/detailed/{report_id}",
            host=FINANCE_HOST,
            token=self.home_token,
            body={"limit": 2, "rrdId": second_rrd},
        )
        self.assertEqual(status, 200)
        self.assertTrue(all(row["rrdId"] > second_rrd for row in more))

        status, _, empty = self.request(
            "POST",
            f"/api/finance/v1/sales-reports/detailed/{report_id}",
            host=FINANCE_HOST,
            token=self.home_token,
            body={"rrdId": 999999999999},
        )
        self.assertEqual(status, 204)
        self.assertIsNone(empty)

        status, _, period_details = self.request(
            "POST",
            "/api/finance/v1/sales-reports/detailed",
            host=FINANCE_HOST,
            token=self.home_token,
            body={"dateFrom": date_from, "dateTo": date_to, "period": "daily", "limit": 3},
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(period_details), 3)

        status, _, fields = self.request(
            "POST",
            f"/api/finance/v1/sales-reports/detailed/{report_id}",
            host=FINANCE_HOST,
            token=self.home_token,
            body={"limit": 1, "fields": ["rrdId", "srid", "nmId", "forPay"]},
        )
        self.assertEqual(status, 200)
        self.assertEqual(set(fields[0].keys()), {"rrdId", "srid", "nmId", "forPay"})

        status, _, weekly = self.request(
            "POST",
            "/api/finance/v1/sales-reports/list",
            host=FINANCE_HOST,
            token=self.home_token,
            body={"dateFrom": date_from, "dateTo": date_to, "period": "weekly"},
        )
        self.assertEqual(status, 200)
        self.assertTrue(weekly)

        status, _, balance = self.request(
            "GET",
            "/api/v1/account/balance",
            host=FINANCE_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(balance["currency"], "RUB")
        self.assertIn("current", balance)
        self.assertIn("for_withdraw", balance)

        status, _, error = self.request(
            "POST",
            "/api/finance/v1/sales-reports/list",
            host=FINANCE_HOST,
            token=self.home_token,
            body={},
        )
        self.assertEqual(status, 400)

        status, _, error = self.request(
            "POST",
            "/api/finance/v1/sales-reports/detailed/999999999",
            host=FINANCE_HOST,
            token=self.home_token,
            body={},
        )
        self.assertEqual(status, 404)

    def test_buyer_return_claims(self) -> None:
        status, _, page = self.request(
            "GET",
            "/api/v1/claims?limit=3",
            host=RETURNS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(page["claims"]), 3)
        claim = page["claims"][0]
        for key in ["id", "nm_id", "srid", "dt", "status", "status_ex", "imt_name", "price", "currency_code"]:
            self.assertIn(key, claim)

        status, _, by_id = self.request(
            "GET",
            f"/api/v1/claims?id={claim['id']}",
            host=RETURNS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(by_id["claims"]), 1)
        self.assertEqual(by_id["claims"][0]["id"], claim["id"])

        status, _, by_nm = self.request(
            "GET",
            f"/api/v1/claims?nm_id={claim['nm_id']}&limit=200",
            host=RETURNS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertTrue(all(item["nm_id"] == claim["nm_id"] for item in by_nm["claims"]))

        status, _, archived = self.request(
            "GET",
            "/api/v1/claims?is_archive=true&limit=200",
            host=RETURNS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertTrue(archived["claims"])

    def test_limited_profile_has_empty_stage_three_data(self) -> None:
        status, _, orders = self.request(
            "GET",
            "/api/v3/orders?limit=5&next=0",
            host=MARKETPLACE_HOST,
            token=self.limited_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(orders["orders"], [])

        status, _, new_orders = self.request(
            "GET",
            "/api/v3/orders/new",
            host=MARKETPLACE_HOST,
            token=self.limited_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(new_orders["orders"], [])

        status, _, error = self.request(
            "POST",
            "/api/analytics/v1/order-feed",
            host=ANALYTICS_HOST,
            token=self.limited_token,
            body={"selectedPeriod": {"start": db.utcnow().isoformat()}},
        )
        self.assertEqual(status, 403)

        status, _, error = self.request(
            "GET",
            "/api/v1/account/balance",
            host=FINANCE_HOST,
            token=self.limited_token,
        )
        self.assertEqual(status, 403)

        status, _, error = self.request(
            "GET",
            "/api/v1/claims",
            host=RETURNS_HOST,
            token=self.limited_token,
        )
        self.assertEqual(status, 403)


    def test_advertising_campaigns_stats_budget_balance_and_upd(self) -> None:
        status, _, counts = self.request(
            "GET",
            "/adv/v1/promotion/count",
            host=ADVERT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(counts["all"], 4)
        self.assertEqual(sum(item["count"] for item in counts["adverts"]), 4)

        status, _, page = self.request(
            "GET",
            "/api/advert/v3/adverts?limit=2",
            host=ADVERT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(page["adverts"]), 2)
        self.assertEqual(page["next"], "2")
        campaign = page["adverts"][0]
        self.assertIn("advertId", campaign)
        self.assertIn("settings", campaign)
        self.assertIn("nms", campaign)
        self.assertEqual(campaign["currency"], "RUB")

        status, _, page_two = self.request(
            "GET",
            "/api/advert/v3/adverts?limit=2&next=2",
            host=ADVERT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(page_two["adverts"]), 2)

        status, _, active = self.request(
            "GET",
            "/api/advert/v3/adverts?statuses=9",
            host=ADVERT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(active["adverts"]), 2)
        self.assertTrue(all(item["status"] == 9 for item in active["adverts"]))

        status, _, cpc = self.request(
            "GET",
            "/api/advert/v3/adverts?paymentType=cpc",
            host=ADVERT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(cpc["adverts"]), 2)

        status, _, only_one = self.request(
            "GET",
            "/api/advert/v3/adverts?advertIds=1234501",
            host=ADVERT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual([item["advertId"] for item in only_one["adverts"]], [1234501])

        now = db.utcnow()
        begin = (now - timedelta(days=5)).date().isoformat()
        end = now.date().isoformat()
        status, _, stats = self.request(
            "GET",
            f"/api/advert/v4/fullstats?advertIds=1234501&beginDate={begin}&endDate={end}",
            host=ADVERT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertTrue(stats["rows"])
        row = stats["rows"][0]
        for key in ["advertId", "nmId", "date", "placement", "conversionType", "views", "clicks", "sum", "orders", "sumPrice"]:
            self.assertIn(key, row)

        status, _, error = self.request(
            "GET",
            "/api/advert/v4/fullstats",
            host=ADVERT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 400)

        status, _, error = self.request(
            "GET",
            f"/api/advert/v4/fullstats?advertIds=1234501&beginDate={(now - timedelta(days=40)).date().isoformat()}&endDate={end}",
            host=ADVERT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 400)

        status, _, upd = self.request(
            "GET",
            f"/adv/v1/upd?from={begin}&to={end}",
            host=ADVERT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertTrue(upd)
        self.assertIn("updSum", upd[0])
        self.assertEqual(upd[0]["advertId"], 1234501)

        status, _, error = self.request(
            "GET",
            "/adv/v1/upd?from=2026-01-01&to=2026-03-01",
            host=ADVERT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 400)

        status, _, budget = self.request(
            "POST",
            "/api/advert/v2/budget",
            host=ADVERT_HOST,
            token=self.home_token,
            body={"advertIds": [1234501, 1234502]},
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(budget["adverts"]), 2)
        self.assertEqual(budget["adverts"][0]["currency"], "RUB")
        self.assertIn("total", budget["adverts"][0])

        status, _, error = self.request(
            "POST",
            "/api/advert/v2/budget",
            host=ADVERT_HOST,
            token=self.home_token,
            body={},
        )
        self.assertEqual(status, 400)

        status, _, balance = self.request(
            "GET",
            "/adv/v1/balance",
            host=ADVERT_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        for key in ["balance", "net", "currency", "bonus", "cashbacks"]:
            self.assertIn(key, balance)

    def test_feedbacks_list_counts_and_reply(self) -> None:
        status, _, page = self.request(
            "GET",
            "/api/v1/feedbacks?isAnswered=false&take=5&skip=0",
            host=FEEDBACKS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        data = page["data"]
        self.assertEqual(len(data["feedbacks"]), 5)
        self.assertGreater(data["countUnanswered"], 0)
        self.assertGreater(data["countArchive"], 0)
        feedback = data["feedbacks"][0]
        for key in ["id", "text", "productValuation", "createdDate", "productDetails", "userName"]:
            self.assertIn(key, feedback)
        self.assertIsNone(feedback["answer"])
        initial_unanswered = data["countUnanswered"]

        status, _, count = self.request(
            "GET",
            "/api/v1/feedbacks/count?isAnswered=false",
            host=FEEDBACKS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(count["data"], initial_unanswered)

        status, _, unanswered = self.request(
            "GET",
            "/api/v1/feedbacks/count-unanswered",
            host=FEEDBACKS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(unanswered["data"]["countUnanswered"], initial_unanswered)
        self.assertIn("valuation", unanswered["data"])
        self.assertIn("countUnansweredToday", unanswered["data"])

        status, _, archive = self.request(
            "GET",
            "/api/v1/feedbacks/archive?take=2&skip=0",
            host=FEEDBACKS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(archive["data"]["feedbacks"]), 2)

        status, _, single = self.request(
            "GET",
            f"/api/v1/feedback?id={feedback['id']}",
            host=FEEDBACKS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(single["data"]["id"], feedback["id"])

        status, _, _ = self.request(
            "POST",
            "/api/v1/feedbacks/answer",
            host=FEEDBACKS_HOST,
            token=self.home_token,
            body={"id": feedback["id"], "text": "Спасибо за отзыв, всё исправим."},
        )
        self.assertEqual(status, 204)

        status, _, answered = self.request(
            "GET",
            f"/api/v1/feedback?id={feedback['id']}",
            host=FEEDBACKS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(answered["data"]["answer"]["text"], "Спасибо за отзыв, всё исправим.")

        status, _, page = self.request(
            "GET",
            "/api/v1/feedbacks?isAnswered=false&take=5&skip=0",
            host=FEEDBACKS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertNotIn(feedback["id"], {item["id"] for item in page["data"]["feedbacks"]})
        self.assertEqual(page["data"]["countUnanswered"], initial_unanswered - 1)

        status, _, count = self.request(
            "GET",
            "/api/v1/feedbacks/count?isAnswered=false",
            host=FEEDBACKS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(count["data"], initial_unanswered - 1)

        status, _, _ = self.request(
            "PATCH",
            "/api/v1/feedbacks/answer",
            host=FEEDBACKS_HOST,
            token=self.home_token,
            body={"id": feedback["id"], "text": "Спасибо за отзыв, всё уже исправлено."},
        )
        self.assertEqual(status, 204)
        status, _, edited = self.request(
            "GET",
            f"/api/v1/feedback?id={feedback['id']}",
            host=FEEDBACKS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(edited["data"]["answer"]["text"], "Спасибо за отзыв, всё уже исправлено.")

        status, _, _ = self.request(
            "POST",
            "/api/v1/feedbacks/answer",
            host=FEEDBACKS_HOST,
            token=self.home_token,
            body={"id": "unknown-feedback-id", "text": "Ответ на неизвестный отзыв"},
        )
        self.assertEqual(status, 204)

        status, _, error = self.request(
            "POST",
            "/api/v1/feedbacks/answer",
            host=FEEDBACKS_HOST,
            token=self.home_token,
            body={"id": feedback["id"], "text": "x"},
        )
        self.assertEqual(status, 400)

        status, _, error = self.request(
            "GET",
            "/api/v1/feedbacks?take=5&skip=0",
            host=FEEDBACKS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 400)

        status, _, error = self.request(
            "GET",
            "/api/v1/feedbacks?isAnswered=false&skip=0",
            host=FEEDBACKS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 400)

        status, _, error = self.request(
            "GET",
            "/api/v1/feedbacks?isAnswered=false&take=5&skip=0&order=invalid",
            host=FEEDBACKS_HOST,
            token=self.home_token,
        )
        self.assertEqual(status, 400)

    def test_item_rating_report_filters_sort_pagination(self) -> None:
        now = db.utcnow()
        start = (now - timedelta(days=29)).date().isoformat()
        end = now.date().isoformat()
        status, _, payload = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "currentPeriod": {"start": start, "end": end},
                "orderBy": {"field": "feedbackCount", "mode": "desc"},
                "offset": 0,
                "limit": 5,
            },
        )
        self.assertEqual(status, 200)
        data = payload["data"]
        self.assertIn("sellerRating", data)
        self.assertIn("feedbackIncrease", data)
        self.assertEqual(len(data["items"]), 5)
        item = data["items"][0]
        for key in ["nmId", "vendorCode", "subjectId", "subjectName", "rating", "feedbackRating", "feedbackCount", "fiveStar", "disqualified", "isShadowed"]:
            self.assertIn(key, item)

        status, _, all_items = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "currentPeriod": {"start": start, "end": end},
                "orderBy": {"field": "feedbackCount", "mode": "desc"},
                "offset": 0,
                "limit": 1000,
            },
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(all_items["data"]["items"]), 100)

        counts = [item["feedbackCount"]["current"] for item in all_items["data"]["items"]]
        self.assertEqual(counts, sorted(counts, reverse=True))

        status, _, by_nm = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "currentPeriod": {"start": start, "end": end},
                "orderBy": {"field": "feedbackCount", "mode": "desc"},
                "offset": 0,
                "nmIds": [item["nmId"]],
            },
        )
        self.assertEqual(status, 200)
        self.assertEqual([row["nmId"] for row in by_nm["data"]["items"]], [item["nmId"]])

        status, _, by_subject = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "currentPeriod": {"start": start, "end": end},
                "orderBy": {"field": "feedbackCount", "mode": "desc"},
                "offset": 0,
                "subjectIds": [item["subjectId"]],
                "limit": 1000,
            },
        )
        self.assertEqual(status, 200)
        self.assertTrue(by_subject["data"]["items"])
        self.assertTrue(all(row["subjectId"] == item["subjectId"] for row in by_subject["data"]["items"]))

        status, _, by_brand = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "currentPeriod": {"start": start, "end": end},
                "orderBy": {"field": "feedbackCount", "mode": "desc"},
                "offset": 0,
                "brandNames": [item["brandName"]],
                "limit": 1000,
            },
        )
        self.assertEqual(status, 200)
        self.assertTrue(by_brand["data"]["items"])

        status, _, by_tag = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "currentPeriod": {"start": start, "end": end},
                "orderBy": {"field": "feedbackCount", "mode": "desc"},
                "offset": 0,
                "tagIds": [1],
            },
        )
        self.assertEqual(status, 200)
        self.assertEqual(by_tag["data"]["items"], [])

        status, _, shadowed = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "currentPeriod": {"start": start, "end": end},
                "orderBy": {"field": "feedbackCount", "mode": "desc"},
                "offset": 0,
                "onlyShadowedNms": True,
            },
        )
        self.assertEqual(status, 200)
        self.assertEqual(shadowed["data"]["items"], [])

        status, _, with_sales = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "currentPeriod": {"start": start, "end": end},
                "orderBy": {"field": "feedbackCount", "mode": "desc"},
                "offset": 0,
                "isNotIncludeNmsWithoutSales": True,
                "limit": 1000,
            },
        )
        self.assertEqual(status, 200)
        self.assertEqual(len(with_sales["data"]["items"]), 100)

        status, _, error = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={"orderBy": {"field": "feedbackCount", "mode": "desc"}, "offset": 0},
        )
        self.assertEqual(status, 400)

        status, _, error = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={"currentPeriod": {"start": start, "end": end}, "offset": 0},
        )
        self.assertEqual(status, 400)

        status, _, error = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "currentPeriod": {"start": start, "end": end},
                "orderBy": {"field": "feedbackCount", "mode": "desc"},
            },
        )
        self.assertEqual(status, 400)

        status, _, error = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.home_token,
            body={
                "currentPeriod": {
                    "start": (now - timedelta(days=400)).date().isoformat(),
                    "end": end,
                },
                "orderBy": {"field": "feedbackCount", "mode": "desc"},
                "offset": 0,
            },
        )
        self.assertEqual(status, 400)

    def test_limited_profile_has_empty_stage_four_data(self) -> None:
        status, _, _ = self.request(
            "GET",
            "/adv/v1/promotion/count",
            host=ADVERT_HOST,
            token=self.limited_token,
        )
        self.assertEqual(status, 403)

        status, _, _ = self.request(
            "GET",
            "/api/advert/v3/adverts",
            host=ADVERT_HOST,
            token=self.limited_token,
        )
        self.assertEqual(status, 403)

        status, _, _ = self.request(
            "GET",
            "/api/advert/v4/fullstats?advertIds=1234501&beginDate=2026-12-20&endDate=2026-12-25",
            host=ADVERT_HOST,
            token=self.limited_token,
        )
        self.assertEqual(status, 403)

        status, _, _ = self.request(
            "GET",
            "/api/v1/feedbacks?isAnswered=false&take=5&skip=0",
            host=FEEDBACKS_HOST,
            token=self.limited_token,
        )
        self.assertEqual(status, 403)

        status, _, _ = self.request(
            "POST",
            "/api/analytics/v2/item-rating",
            host=ANALYTICS_HOST,
            token=self.limited_token,
            body={
                "currentPeriod": {"start": "2026-12-03", "end": "2027-01-01"},
                "orderBy": {"field": "feedbackCount", "mode": "desc"},
                "offset": 0,
            },
        )
        self.assertEqual(status, 403)


class MockWBResetTest(unittest.TestCase):
    def setUp(self) -> None:
        os.environ["MOCK_WB_QUIET"] = "1"
        self.temp_dir = tempfile.TemporaryDirectory()
        self.db_path = Path(self.temp_dir.name) / "wb.sqlite"
        db.seed_database(self.db_path, force=True)
        self.httpd = server.MockWBHTTPServer(("127.0.0.1", 0), server.MockWBHandler, self.db_path)
        self.port = self.httpd.server_address[1]
        self.thread = threading.Thread(target=self.httpd.serve_forever, daemon=True)
        self.thread.start()

    def tearDown(self) -> None:
        self.httpd.shutdown()
        self.httpd.server_close()
        self.thread.join(timeout=5)
        self.temp_dir.cleanup()

    def request(self, method: str, path: str, *, host: str, token: str | None = None):
        headers = {"Host": host, "Content-Type": "application/json"}
        if token is not None:
            headers["Authorization"] = token
        request = urllib.request.Request(
            f"http://127.0.0.1:{self.port}{path}",
            method=method,
            headers=headers,
        )
        try:
            with urllib.request.urlopen(request) as response:
                raw = response.read()
                return response.status, json.loads(raw) if raw else {}
        except urllib.error.HTTPError as error:
            raw = error.read()
            error.close()
            return error.code, json.loads(raw) if raw else {}

    def test_reset_reseeds_profiles_and_invalidates_old_tokens(self) -> None:
        old_token = db.show_tokens(self.db_path)[0]["token"]
        status, payload = self.request("POST", "/__mock/reset", host="mock-wb")
        self.assertEqual(status, 200)
        self.assertEqual(payload["status"], "reset")

        status, payload = self.request(
            "GET",
            "/api/v1/seller-info",
            host=COMMON_HOST,
            token=old_token,
        )
        self.assertEqual(status, 401)

        new_token = db.show_tokens(self.db_path)[0]["token"]
        status, payload = self.request(
            "GET",
            "/api/v1/seller-info",
            host=COMMON_HOST,
            token=new_token,
        )
        self.assertEqual(status, 200)
        self.assertEqual(payload["name"], "WB Home Mock")

        status, payload = self.request("GET", "/__mock/health", host="mock-wb")
        self.assertEqual(status, 200)
        self.assertEqual(payload["stage"], 4)
        self.assertEqual(len(payload["stores"]), 2)
        self.assertEqual(payload["totals"]["products"], 100)


if __name__ == "__main__":
    unittest.main()
