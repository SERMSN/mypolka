from __future__ import annotations

import json
import os
import sys
import tempfile
import threading
import unittest
import urllib.request
from datetime import timedelta
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

import db  # noqa: E402
import server  # noqa: E402


class MockActivityExtensionTest(unittest.TestCase):
    def test_extension_appends_activity_without_adding_products(self) -> None:
        for profile in db.STORE_PROFILES:
            with self.subTest(store=profile["name"]), tempfile.TemporaryDirectory() as temp_dir:
                path = Path(temp_dir) / f"{profile['key']}.sqlite"
                db.seed_database(path, force=True, profile=profile)
                conn = db.connect(path)

                try:
                    now = db.utcnow()
                    cutoff = (now - timedelta(days=2)).date().isoformat()
                    product_ids_before = {
                        row[0] for row in conn.execute("SELECT product_id FROM products").fetchall()
                    }

                    conn.execute(
                        "DELETE FROM postings WHERE substr(in_process_at, 1, 10) >= ?",
                        (cutoff,),
                    )
                    conn.execute("DELETE FROM finance_accruals WHERE accrual_date >= ?", (cutoff,))
                    conn.execute("DELETE FROM campaign_stats WHERE date >= ?", (cutoff,))
                    conn.commit()

                    result = db.extend_activity(conn, profile, now)
                    product_ids_after = {
                        row[0] for row in conn.execute("SELECT product_id FROM products").fetchall()
                    }

                    self.assertGreater(result["postings"], 0)
                    self.assertGreater(result["finance_accruals"], 0)
                    self.assertGreater(result["campaign_stats"], 0)
                    self.assertEqual(product_ids_after, product_ids_before)

                    latest_posting = conn.execute("SELECT MAX(in_process_at) FROM postings").fetchone()[0]
                    latest_finance = conn.execute("SELECT MAX(accrual_date) FROM finance_accruals").fetchone()[0]
                    latest_stats = conn.execute("SELECT MAX(date) FROM campaign_stats").fetchone()[0]
                    self.assertEqual(str(latest_posting)[:10], now.date().isoformat())
                    self.assertEqual(str(latest_finance), now.date().isoformat())
                    self.assertEqual(str(latest_stats), now.date().isoformat())

                    new_postings = conn.execute(
                        "SELECT COUNT(*) FROM postings WHERE substr(in_process_at, 1, 10) >= ?",
                        (cutoff,),
                    ).fetchone()[0]
                    new_finance = conn.execute(
                        """
                        SELECT COUNT(*) FROM finance_accruals
                        WHERE accrual_date >= ? AND type_id IN (1, 3)
                        """,
                        (cutoff,),
                    ).fetchone()[0]
                    self.assertGreater(new_postings, 0)
                    self.assertGreater(new_finance, 0)
                finally:
                    conn.close()

    def test_http_health_extends_missing_activity(self) -> None:
        os.environ["MOCK_OZON_QUIET"] = "1"

        with tempfile.TemporaryDirectory() as temp_dir:
            path = Path(temp_dir) / "ozon.sqlite"
            db.seed_all_databases(path)
            now = db.utcnow()
            cutoff = (now - timedelta(days=2)).date().isoformat()
            products_before = 0
            postings_before = 0

            for store_path in db.store_db_paths(path):
                conn = db.connect(store_path)
                try:
                    products_before += conn.execute("SELECT COUNT(*) FROM products").fetchone()[0]
                    conn.execute(
                        "DELETE FROM postings WHERE substr(in_process_at, 1, 10) >= ?",
                        (cutoff,),
                    )
                    conn.execute("DELETE FROM finance_accruals WHERE accrual_date >= ?", (cutoff,))
                    conn.execute("DELETE FROM campaign_stats WHERE date >= ?", (cutoff,))
                    conn.commit()
                    postings_before += conn.execute("SELECT COUNT(*) FROM postings").fetchone()[0]
                finally:
                    conn.close()

            httpd = server.MockHTTPServer(("127.0.0.1", 0), server.MockHandler, path)
            thread = threading.Thread(target=httpd.serve_forever, daemon=True)
            thread.start()

            try:
                port = httpd.server_address[1]

                with urllib.request.urlopen(f"http://127.0.0.1:{port}/__mock/health") as response:
                    health = json.loads(response.read())
            finally:
                httpd.shutdown()
                httpd.server_close()
                thread.join(timeout=5)

            products_after = 0

            for store_path in db.store_db_paths(path):
                conn = db.connect(store_path)
                try:
                    products_after += conn.execute("SELECT COUNT(*) FROM products").fetchone()[0]
                finally:
                    conn.close()

            self.assertGreater(health["postings"], postings_before)
            self.assertEqual(products_after, products_before)


if __name__ == "__main__":
    unittest.main()
