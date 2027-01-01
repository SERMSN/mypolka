from __future__ import annotations

import base64
import hashlib
import hmac
import json
import os
import random
import sqlite3
import uuid
from datetime import datetime, timedelta, timezone
from pathlib import Path
from typing import Any

import seed_activity
import seed_engagement
import seed_data

DEFAULT_DB_PATH = Path(os.environ.get("MOCK_WB_DB", "/app/data/wb.sqlite"))
JWT_SECRET = os.environ.get("MOCK_WB_JWT_SECRET", "mock-wb-jwt-secret")
TOKEN_LIFETIME_DAYS = 180
STAGE = 4

# WB token payload category bits. Position 0 is unused/reserved.
CATEGORY_BITS = {
    "content": 1,
    "analytics": 2,
    "prices": 3,
    "marketplace": 4,
    "statistics": 5,
    "promotion": 6,
    "questions": 7,
    "chat": 9,
    "supplies": 10,
    "returns": 11,
    "documents": 12,
    "finance": 13,
    "users": 16,
}
READ_ONLY_BIT = 30

TOKEN_ACC = {
    "base": 1,
    "test": 2,
    "personal": 3,
    "service": 4,
}

STORE_PROFILES: list[dict[str, Any]] = [
    {
        "key": "home",
        "name": "WB Home Mock",
        "seller_name": "WB Home Mock",
        "sid": "11111111-1111-4111-8111-111111111111",
        "tin": "7700000001",
        "country": "ru",
        "theme": "home",
        "target_products": 100,
        "tokens": [
            {
                "key": "personal",
                "name": "WB Home Personal token",
                "token_type": "personal",
                "categories": [
                    "content",
                    "analytics",
                    "prices",
                    "marketplace",
                    "statistics",
                    "promotion",
                    "questions",
                    "returns",
                    "finance",
                ],
                "read_only": False,
                "service_id": None,
            },
        ],
    },
    {
        "key": "limited",
        "name": "WB Limited Mock",
        "seller_name": "WB Limited Mock",
        "sid": "22222222-2222-4222-8222-222222222222",
        "tin": "7700000002",
        "country": "ru",
        "theme": "limited",
        "target_products": 40,
        "tokens": [
            {
                "key": "limited_base",
                "name": "WB Limited read-only Base token",
                "token_type": "base",
                "categories": ["content", "prices", "marketplace"],
                "read_only": True,
                "service_id": None,
            },
            {
                "key": "limited_expired",
                "name": "WB Limited expired Base token",
                "token_type": "base",
                "categories": ["content", "prices"],
                "read_only": True,
                "service_id": None,
                "expires_in_days": -1,
            },
        ],
    },
]


def utcnow() -> datetime:
    return datetime.now(timezone.utc).replace(microsecond=0)


def iso(value: datetime) -> str:
    return value.astimezone(timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z")


def parse_datetime(value: Any) -> datetime | None:
    if not value:
        return None
    text = str(value)
    if text.endswith("Z"):
        text = text[:-1] + "+00:00"
    try:
        parsed = datetime.fromisoformat(text)
    except ValueError:
        return None
    if parsed.tzinfo is None:
        parsed = parsed.replace(tzinfo=timezone.utc)
    return parsed.astimezone(timezone.utc)


def b64url_encode(raw: bytes) -> str:
    return base64.urlsafe_b64encode(raw).rstrip(b"=").decode("ascii")


def b64url_decode(value: str) -> bytes:
    return base64.urlsafe_b64decode(value + "=" * (-len(value) % 4))


def jwt_encode(payload: dict[str, Any]) -> str:
    header = {"alg": "HS256", "typ": "JWT"}
    head = b64url_encode(json.dumps(header, separators=(",", ":")).encode())
    body = b64url_encode(json.dumps(payload, separators=(",", ":")).encode())
    signing_input = f"{head}.{body}".encode()
    signature = hmac.new(JWT_SECRET.encode(), signing_input, hashlib.sha256).digest()
    return f"{head}.{body}.{b64url_encode(signature)}"


def jwt_decode(token: str) -> dict[str, Any] | None:
    if not token:
        return None
    parts = token.split(".")
    if len(parts) != 3:
        return None
    head, body, signature = parts
    signing_input = f"{head}.{body}".encode()
    expected = hmac.new(JWT_SECRET.encode(), signing_input, hashlib.sha256).digest()
    try:
        actual = b64url_decode(signature)
    except Exception:
        return None
    if not hmac.compare_digest(expected, actual):
        return None
    try:
        payload = json.loads(b64url_decode(body))
    except Exception:
        return None
    if not isinstance(payload, dict):
        return None
    try:
        exp = int(payload.get("exp", 0))
    except (TypeError, ValueError):
        return None
    if exp < int(utcnow().timestamp()):
        return None
    return payload


def categories_mask(categories: list[str] | tuple[str, ...]) -> int:
    mask = 0
    for category in categories:
        bit = CATEGORY_BITS.get(str(category))
        if bit is not None:
            mask |= 1 << bit
    return mask


def make_token(
    *,
    sid: str,
    token_type: str,
    categories: list[str],
    read_only: bool,
    expires_at: datetime,
    token_id: str | None = None,
    service_id: str | None = None,
    country: str = "ru",
) -> tuple[str, dict[str, Any]]:
    token_id = token_id or str(uuid.uuid4())
    mask = categories_mask(categories)
    if read_only:
        mask |= 1 << READ_ONLY_BIT
    test = token_type == "test"
    payload: dict[str, Any] = {
        "acc": TOKEN_ACC[token_type],
        "s": mask,
        "exp": int(expires_at.timestamp()),
        "sid": sid,
        "id": token_id,
        "c": country,
        "t": test,
    }
    if token_type == "personal":
        payload["for"] = "self"
    elif token_type == "service":
        payload["for"] = "asid:" + (service_id or "mock-service")
    return jwt_encode(payload), payload


def connect(path: str | Path = DEFAULT_DB_PATH) -> sqlite3.Connection:
    target = Path(path)
    target.parent.mkdir(parents=True, exist_ok=True)
    conn = sqlite3.connect(target)
    conn.row_factory = sqlite3.Row
    conn.execute("PRAGMA foreign_keys = ON")
    return conn


def create_schema(conn: sqlite3.Connection) -> None:
    conn.executescript(
        """
        CREATE TABLE IF NOT EXISTS meta (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS stores (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            key TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            seller_name TEXT NOT NULL,
            sid TEXT NOT NULL UNIQUE,
            tin TEXT,
            country TEXT NOT NULL DEFAULT 'ru',
            theme TEXT,
            target_products INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            key TEXT NOT NULL,
            name TEXT NOT NULL,
            jti TEXT NOT NULL UNIQUE,
            token TEXT NOT NULL UNIQUE,
            token_type TEXT NOT NULL,
            acc INTEGER NOT NULL,
            categories_mask INTEGER NOT NULL,
            categories TEXT NOT NULL,
            read_only INTEGER NOT NULL DEFAULT 0,
            service_id TEXT,
            test INTEGER NOT NULL DEFAULT 0,
            expires_at TEXT NOT NULL,
            created_at TEXT NOT NULL,
            active INTEGER NOT NULL DEFAULT 1,
            UNIQUE(store_id, key)
        );

        CREATE TABLE IF NOT EXISTS categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            subject_id INTEGER NOT NULL,
            subject_name TEXT NOT NULL,
            parent_id INTEGER,
            parent_name TEXT,
            UNIQUE(store_id, subject_id)
        );

        CREATE TABLE IF NOT EXISTS cards (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            nm_id INTEGER NOT NULL,
            vendor_code TEXT NOT NULL,
            brand TEXT,
            subject_id INTEGER,
            subject_name TEXT,
            title TEXT,
            description TEXT,
            imt_id INTEGER,
            nm_uuid TEXT,
            gtin TEXT,
            need_kiz INTEGER NOT NULL DEFAULT 0,
            kiz_marked INTEGER NOT NULL DEFAULT 0,
            dimensions TEXT,
            wholesale TEXT,
            documents TEXT,
            photos TEXT NOT NULL DEFAULT '[]',
            video TEXT NOT NULL DEFAULT '[]',
            characteristics TEXT NOT NULL DEFAULT '[]',
            sizes TEXT NOT NULL DEFAULT '[]',
            tags TEXT NOT NULL DEFAULT '[]',
            raw TEXT,
            created_at TEXT,
            updated_at TEXT,
            UNIQUE(store_id, nm_id)
        );

        CREATE TABLE IF NOT EXISTS prices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            nm_id INTEGER NOT NULL,
            size_id INTEGER,
            price REAL NOT NULL DEFAULT 0,
            discount INTEGER NOT NULL DEFAULT 0,
            club_discount INTEGER NOT NULL DEFAULT 0,
            currency TEXT NOT NULL DEFAULT 'RUB',
            raw TEXT,
            updated_at TEXT,
            UNIQUE(store_id, nm_id, size_id)
        );

        CREATE TABLE IF NOT EXISTS warehouses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            warehouse_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            office_id INTEGER,
            kind TEXT NOT NULL DEFAULT 'seller',
            wb_store_id INTEGER,
            cargo_type INTEGER,
            delivery_type INTEGER,
            is_deleting INTEGER NOT NULL DEFAULT 0,
            is_processing INTEGER NOT NULL DEFAULT 0,
            region_name TEXT,
            country_name TEXT,
            city TEXT,
            address TEXT,
            federal_district TEXT,
            latitude REAL,
            longitude REAL,
            selected INTEGER NOT NULL DEFAULT 0,
            raw TEXT,
            UNIQUE(store_id, warehouse_id)
        );

        CREATE TABLE IF NOT EXISTS stocks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            warehouse_id INTEGER NOT NULL,
            nm_id INTEGER NOT NULL,
            chrt_id INTEGER NOT NULL,
            amount INTEGER NOT NULL DEFAULT 0,
            in_way_to_client INTEGER NOT NULL DEFAULT 0,
            in_way_from_client INTEGER NOT NULL DEFAULT 0,
            cargo_type TEXT NOT NULL DEFAULT '',
            updated_at TEXT,
            UNIQUE(store_id, warehouse_id, chrt_id)
        );

        CREATE TABLE IF NOT EXISTS stock_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            snapshot_date TEXT NOT NULL,
            warehouse_id INTEGER NOT NULL,
            nm_id INTEGER NOT NULL,
            chrt_id INTEGER NOT NULL,
            amount INTEGER NOT NULL DEFAULT 0,
            UNIQUE(store_id, snapshot_date, warehouse_id, chrt_id)
        );

        CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            order_id INTEGER NOT NULL,
            srid TEXT,
            rid TEXT,
            order_uid TEXT,
            nm_id INTEGER NOT NULL,
            vendor_code TEXT,
            article TEXT,
            chrt_id INTEGER,
            price REAL,
            converted_price REAL,
            currency_code TEXT,
            converted_currency_code TEXT,
            status TEXT,
            supplier_status TEXT,
            wb_status TEXT,
            warehouse_id INTEGER,
            office_id INTEGER,
            cargo_type INTEGER,
            cross_border_type INTEGER,
            is_zero_order INTEGER NOT NULL DEFAULT 0,
            is_b2b INTEGER NOT NULL DEFAULT 0,
            destination_city TEXT,
            destination_district TEXT,
            is_fbo INTEGER NOT NULL DEFAULT 0,
            raw TEXT,
            created_at TEXT,
            updated_at TEXT,
            UNIQUE(store_id, order_id)
        );

        CREATE TABLE IF NOT EXISTS order_feed (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            srid TEXT NOT NULL,
            order_uid TEXT,
            nm_id INTEGER,
            chrt_id INTEGER,
            status TEXT NOT NULL,
            cancel_type TEXT,
            seller_price REAL,
            warehouse_name TEXT,
            warehouse_region TEXT,
            is_mp INTEGER NOT NULL DEFAULT 0,
            destination_city TEXT,
            destination_district TEXT,
            is_b2b INTEGER NOT NULL DEFAULT 0,
            raw TEXT,
            status_at TEXT NOT NULL,
            created_at TEXT,
            updated_at TEXT,
            UNIQUE(store_id, srid)
        );

        CREATE TABLE IF NOT EXISTS sales (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            sale_id TEXT NOT NULL,
            srid TEXT,
            order_uid TEXT,
            nm_id INTEGER,
            sale_date TEXT,
            finished_price REAL,
            price_with_disc REAL,
            spp REAL,
            is_storno INTEGER NOT NULL DEFAULT 0,
            raw TEXT,
            UNIQUE(store_id, sale_id)
        );

        CREATE TABLE IF NOT EXISTS finance_reports (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            report_id INTEGER NOT NULL,
            date_from TEXT NOT NULL,
            date_to TEXT NOT NULL,
            create_date TEXT,
            currency TEXT NOT NULL DEFAULT 'RUB',
            period TEXT,
            report_type INTEGER,
            seller_finance_name TEXT,
            totals TEXT NOT NULL DEFAULT '{}',
            raw TEXT,
            UNIQUE(store_id, report_id)
        );

        CREATE TABLE IF NOT EXISTS finance_details (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            report_id INTEGER NOT NULL,
            rrd_id INTEGER NOT NULL,
            srid TEXT,
            order_uid TEXT,
            nm_id INTEGER,
            sale_date TEXT,
            sale_dt TEXT,
            order_dt TEXT,
            document_type TEXT,
            retail_amount REAL,
            for_pay REAL,
            commission REAL,
            logistics REAL,
            storage REAL,
            penalty REAL,
            acquiring REAL,
            currency TEXT NOT NULL DEFAULT 'RUB',
            raw TEXT,
            UNIQUE(store_id, report_id, rrd_id)
        );

        CREATE TABLE IF NOT EXISTS finance_balance (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL UNIQUE REFERENCES stores(id) ON DELETE CASCADE,
            currency TEXT NOT NULL DEFAULT 'RUB',
            current REAL NOT NULL DEFAULT 0,
            for_withdraw REAL NOT NULL DEFAULT 0,
            updated_at TEXT
        );

        CREATE TABLE IF NOT EXISTS promotion_balances (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL UNIQUE REFERENCES stores(id) ON DELETE CASCADE,
            balance INTEGER NOT NULL DEFAULT 0,
            net INTEGER NOT NULL DEFAULT 0,
            currency TEXT NOT NULL DEFAULT 'RUB',
            bonus INTEGER NOT NULL DEFAULT 0,
            cashbacks TEXT NOT NULL DEFAULT '[]',
            raw TEXT
        );

        CREATE TABLE IF NOT EXISTS campaigns (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            advert_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            type TEXT,
            status TEXT,
            payment_type TEXT,
            budget REAL,
            daily_budget REAL,
            start_date TEXT,
            end_date TEXT,
            raw TEXT,
            UNIQUE(store_id, advert_id)
        );

        CREATE TABLE IF NOT EXISTS ad_stats (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            advert_id INTEGER NOT NULL,
            dt TEXT NOT NULL,
            nm_id INTEGER,
            placement TEXT,
            conversion_type TEXT,
            views INTEGER NOT NULL DEFAULT 0,
            clicks INTEGER NOT NULL DEFAULT 0,
            spend REAL NOT NULL DEFAULT 0,
            orders INTEGER NOT NULL DEFAULT 0,
            revenue REAL NOT NULL DEFAULT 0,
            raw TEXT,
            UNIQUE(store_id, advert_id, dt, nm_id, placement, conversion_type)
        );

        CREATE TABLE IF NOT EXISTS feedbacks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            feedback_id TEXT NOT NULL,
            nm_id INTEGER,
            product_valuation INTEGER,
            text TEXT,
            created_date TEXT,
            is_answered INTEGER NOT NULL DEFAULT 0,
            answer TEXT,
            photos TEXT NOT NULL DEFAULT '[]',
            video TEXT,
            order_status TEXT,
            raw TEXT,
            UNIQUE(store_id, feedback_id)
        );

        CREATE TABLE IF NOT EXISTS item_ratings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            nm_id INTEGER NOT NULL,
            rating REAL,
            feedback_rating REAL,
            feedback_count INTEGER,
            hidden INTEGER NOT NULL DEFAULT 0,
            raw TEXT,
            UNIQUE(store_id, nm_id)
        );

        CREATE TABLE IF NOT EXISTS seller_ratings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            rating REAL,
            feedback_count INTEGER,
            raw TEXT,
            UNIQUE(store_id)
        );

        CREATE TABLE IF NOT EXISTS return_claims (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            claim_id TEXT NOT NULL,
            nm_id INTEGER,
            srid TEXT,
            status TEXT,
            status_ex INTEGER,
            dt TEXT,
            created_date TEXT,
            reason TEXT,
            user_comment TEXT,
            price REAL,
            currency_code TEXT,
            is_archive INTEGER NOT NULL DEFAULT 0,
            raw TEXT,
            UNIQUE(store_id, claim_id)
        );

        CREATE TABLE IF NOT EXISTS report_tasks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            store_id INTEGER NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
            task_id TEXT NOT NULL,
            report_type TEXT NOT NULL,
            status TEXT NOT NULL,
            payload TEXT,
            result TEXT,
            created_at TEXT NOT NULL,
            completed_at TEXT,
            UNIQUE(store_id, task_id)
        );
        """
    )
    conn.commit()


COLUMN_MIGRATIONS: dict[str, dict[str, str]] = {
    "cards": {
        "imt_id": "INTEGER",
        "nm_uuid": "TEXT",
        "gtin": "TEXT",
        "need_kiz": "INTEGER NOT NULL DEFAULT 0",
        "kiz_marked": "INTEGER NOT NULL DEFAULT 0",
        "dimensions": "TEXT",
        "wholesale": "TEXT",
        "documents": "TEXT",
        "tags": "TEXT NOT NULL DEFAULT '[]'",
        "raw": "TEXT",
    },
    "prices": {
        "raw": "TEXT",
    },
    "warehouses": {
        "wb_store_id": "INTEGER",
        "cargo_type": "INTEGER",
        "delivery_type": "INTEGER",
        "is_deleting": "INTEGER NOT NULL DEFAULT 0",
        "is_processing": "INTEGER NOT NULL DEFAULT 0",
        "region_name": "TEXT",
        "country_name": "TEXT",
        "city": "TEXT",
        "address": "TEXT",
        "federal_district": "TEXT",
        "latitude": "REAL",
        "longitude": "REAL",
        "selected": "INTEGER NOT NULL DEFAULT 0",
        "raw": "TEXT",
    },
    "stocks": {
        "in_way_to_client": "INTEGER NOT NULL DEFAULT 0",
        "in_way_from_client": "INTEGER NOT NULL DEFAULT 0",
        "cargo_type": "TEXT NOT NULL DEFAULT ''",
    },
    "orders": {
        "article": "TEXT",
        "chrt_id": "INTEGER",
        "converted_price": "REAL",
        "currency_code": "TEXT",
        "converted_currency_code": "TEXT",
        "supplier_status": "TEXT",
        "wb_status": "TEXT",
        "office_id": "INTEGER",
        "cargo_type": "INTEGER",
        "cross_border_type": "INTEGER",
        "is_zero_order": "INTEGER NOT NULL DEFAULT 0",
        "is_b2b": "INTEGER NOT NULL DEFAULT 0",
        "destination_city": "TEXT",
        "destination_district": "TEXT",
        "raw": "TEXT",
    },
    "order_feed": {
        "chrt_id": "INTEGER",
        "warehouse_name": "TEXT",
        "warehouse_region": "TEXT",
        "is_mp": "INTEGER NOT NULL DEFAULT 0",
        "destination_city": "TEXT",
        "destination_district": "TEXT",
        "is_b2b": "INTEGER NOT NULL DEFAULT 0",
        "raw": "TEXT",
    },
    "finance_reports": {
        "period": "TEXT",
        "report_type": "INTEGER",
        "seller_finance_name": "TEXT",
    },
    "finance_details": {
        "sale_dt": "TEXT",
        "order_dt": "TEXT",
    },
    "return_claims": {
        "status_ex": "INTEGER",
        "dt": "TEXT",
        "user_comment": "TEXT",
        "price": "REAL",
        "currency_code": "TEXT",
        "is_archive": "INTEGER NOT NULL DEFAULT 0",
    },
}


def _ensure_columns(conn: sqlite3.Connection) -> None:
    for table, columns in COLUMN_MIGRATIONS.items():
        existing = {
            row["name"]
            for row in conn.execute(f'PRAGMA table_info("{table}")').fetchall()
        }
        for name, definition in columns.items():
            if name not in existing:
                conn.execute(f'ALTER TABLE "{table}" ADD COLUMN "{name}" {definition}')
    conn.commit()


def _json(value: Any) -> str:
    return json.dumps(value, ensure_ascii=False, separators=(",", ":"))


def seed_home_catalog(conn: sqlite3.Connection, now: datetime | None = None) -> None:
    now = now or utcnow()
    store = conn.execute("SELECT id FROM stores WHERE key = 'home'").fetchone()
    if store is None:
        return
    store_id = int(store["id"])
    if conn.execute("SELECT COUNT(*) FROM cards WHERE store_id = ?", (store_id,)).fetchone()[0] > 0:
        return

    parent_by_id = {item["id"]: item for item in seed_data.PARENT_CATEGORIES}
    subject_by_id = {item["id"]: item for item in seed_data.SUBJECT_CATEGORIES}
    brand_by_name = {item["name"]: item for item in seed_data.BRANDS}

    for subject in seed_data.SUBJECT_CATEGORIES:
        parent = parent_by_id[subject["parent_id"]]
        conn.execute(
            """
            INSERT OR IGNORE INTO categories (store_id, subject_id, subject_name, parent_id, parent_name)
            VALUES (?, ?, ?, ?, ?)
            """,
            (
                store_id,
                subject["id"],
                subject["name"],
                parent["id"],
                parent["name"],
            ),
        )

    seller_warehouses: list[dict[str, Any]] = []
    for warehouse in seed_data.SELLER_WAREHOUSES:
        raw = {
            "name": warehouse["name"],
            "officeId": warehouse["office_id"],
            "storeId": warehouse["store_id"],
            "id": warehouse["warehouse_id"],
            "cargoType": warehouse["cargo_type"],
            "deliveryType": warehouse["delivery_type"],
            "isDeleting": bool(warehouse["is_deleting"]),
            "isProcessing": bool(warehouse["is_processing"]),
        }
        conn.execute(
            """
            INSERT OR IGNORE INTO warehouses (
                store_id, warehouse_id, name, office_id, kind, wb_store_id,
                cargo_type, delivery_type, is_deleting, is_processing,
                region_name, country_name, city, address, selected, raw
            ) VALUES (?, ?, ?, ?, 'seller', ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)
            """,
            (
                store_id,
                warehouse["warehouse_id"],
                warehouse["name"],
                warehouse["office_id"],
                warehouse["store_id"],
                warehouse["cargo_type"],
                warehouse["delivery_type"],
                int(bool(warehouse["is_deleting"])),
                int(bool(warehouse["is_processing"])),
                warehouse["region_name"],
                warehouse["country_name"],
                warehouse["city"],
                warehouse["address"],
                _json(raw),
            ),
        )
        seller_warehouses.append(warehouse)

    wb_offices: list[dict[str, Any]] = []
    for warehouse in seed_data.WB_OFFICES:
        raw = {
            "federalDistrict": warehouse["federal_district"],
            "address": warehouse["address"],
            "name": warehouse["name"],
            "city": warehouse["city"],
            "id": warehouse["office_id"],
            "longitude": warehouse["longitude"],
            "latitude": warehouse["latitude"],
            "cargoType": 1,
            "deliveryType": 1,
            "selected": True,
        }
        conn.execute(
            """
            INSERT OR IGNORE INTO warehouses (
                store_id, warehouse_id, name, office_id, kind, wb_store_id,
                cargo_type, delivery_type, is_deleting, is_processing,
                region_name, country_name, city, address, federal_district,
                latitude, longitude, selected, raw
            ) VALUES (?, ?, ?, ?, 'wb', 0, 1, 1, 0, 0, ?, ?, ?, ?, ?, ?, ?, 1, ?)
            """,
            (
                store_id,
                warehouse["warehouse_id"],
                warehouse["name"],
                warehouse["office_id"],
                warehouse["region_name"],
                warehouse["country_name"],
                warehouse["city"],
                warehouse["address"],
                warehouse["federal_district"],
                warehouse["latitude"],
                warehouse["longitude"],
                _json(raw),
            ),
        )
        wb_offices.append(warehouse)

    rng = random.Random(seed_data.PRODUCTS_SEED)
    current_stock: list[dict[str, Any]] = []
    product_number = 0
    for base_index, base in enumerate(seed_data.PRODUCT_BASES, start=1):
        subject = subject_by_id[base["subject_id"]]
        parent = parent_by_id[subject["parent_id"]]
        brand = brand_by_name[base["brand"]]
        imt_id = 500000 + base_index
        for variant_index, (variant, factor) in enumerate(base["variants"], start=1):
            product_number += 1
            nm_id = 200000 + product_number
            chrt_id = 700000 + product_number
            price = int(round(base["price"] * factor))
            discount = 20
            club_discount = 5
            discounted_price = round(price * (1 - discount / 100), 2)
            club_discounted_price = round(discounted_price * (1 - club_discount / 100), 2)
            title = f"{base['name']} · {variant}"
            vendor_code = f"{base['offer']}-{variant_index}"
            photos = [
                {
                    "big": f"https://wb-mock.test/media/{nm_id}/big-{photo}.jpg",
                    "c246x328": f"https://wb-mock.test/media/{nm_id}/c246x328-{photo}.jpg",
                    "c516x688": f"https://wb-mock.test/media/{nm_id}/c516x688-{photo}.jpg",
                    "square": f"https://wb-mock.test/media/{nm_id}/square-{photo}.jpg",
                    "tm": f"https://wb-mock.test/media/{nm_id}/tm-{photo}.jpg",
                }
                for photo in range(1, 4)
            ]
            video = f"https://wb-mock.test/video/{nm_id}.mp4" if product_number % 4 == 0 else ""
            characteristics = [
                {"id": 14100, "name": "Назначение", "value": base["name"]},
                {"id": 14101, "name": "Объём", "value": variant},
                {"id": 14102, "name": "Материал", "value": base["material"]},
            ]
            sizes = [
                {
                    "chrtID": chrt_id,
                    "techSize": variant,
                    "wbSize": variant,
                    "skus": [str(900000 + product_number)],
                }
            ]
            dimensions = {
                "length": 10 + (product_number % 20),
                "width": 8 + (product_number % 15),
                "height": 4 + (product_number % 10),
                "weightBrutto": round(0.2 + (product_number % 20) * 0.1, 2),
                "isValid": True,
            }
            wholesale = {"enabled": False}
            documents = {"items": []}
            tags: list[dict[str, Any]] = []
            created_at = iso(now - timedelta(days=90) + timedelta(hours=product_number))
            updated_at = iso(now - timedelta(hours=product_number))
            card = {
                "nmID": nm_id,
                "imtID": imt_id,
                "nmUUID": str(uuid.uuid5(uuid.NAMESPACE_URL, f"wb-mock:{nm_id}")),
                "subjectID": subject["id"],
                "subjectName": subject["name"],
                "vendorCode": vendor_code,
                "brand": brand["name"],
                "title": title,
                "description": base["description"],
                "needKiz": False,
                "kizMarked": False,
                "photos": photos,
                "video": video,
                "wholesale": wholesale,
                "dimensions": dimensions,
                "documents": documents,
                "characteristics": characteristics,
                "sizes": sizes,
                "tags": tags,
                "createdAt": created_at,
                "updatedAt": updated_at,
            }
            conn.execute(
                """
                INSERT INTO cards (
                    store_id, nm_id, vendor_code, brand, subject_id, subject_name, title,
                    description, imt_id, nm_uuid, need_kiz, kiz_marked, dimensions,
                    wholesale, documents, photos, video, characteristics, sizes, tags,
                    raw, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                """,
                (
                    store_id,
                    nm_id,
                    vendor_code,
                    brand["name"],
                    subject["id"],
                    subject["name"],
                    title,
                    base["description"],
                    imt_id,
                    card["nmUUID"],
                    _json(dimensions),
                    _json(wholesale),
                    _json(documents),
                    _json(photos),
                    video,
                    _json(characteristics),
                    _json(sizes),
                    _json(tags),
                    _json(card),
                    created_at,
                    updated_at,
                ),
            )
            price_raw = {
                "nmID": nm_id,
                "sizeID": chrt_id,
                "vendorCode": vendor_code,
                "price": price,
                "currencyIsoCode4217": "RUB",
                "discountedPrice": discounted_price,
                "clubDiscountedPrice": club_discounted_price,
                "discount": discount,
                "clubDiscount": club_discount,
                "techSizeName": variant,
                "editableSizePrice": False,
            }
            conn.execute(
                """
                INSERT INTO prices (
                    store_id, nm_id, size_id, price, discount, club_discount,
                    currency, raw, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, 'RUB', ?, ?)
                """,
                (
                    store_id,
                    nm_id,
                    chrt_id,
                    price,
                    discount,
                    club_discount,
                    _json(price_raw),
                    updated_at,
                ),
            )
            for warehouse in seller_warehouses:
                amount = rng.randint(0, 40)
                current_stock.append(
                    {
                        "warehouse_id": warehouse["warehouse_id"],
                        "nm_id": nm_id,
                        "chrt_id": chrt_id,
                        "amount": amount,
                        "in_way_to_client": 0,
                        "in_way_from_client": 0,
                        "cargo_type": "",
                    }
                )
            for warehouse in wb_offices:
                current_stock.append(
                    {
                        "warehouse_id": warehouse["warehouse_id"],
                        "nm_id": nm_id,
                        "chrt_id": chrt_id,
                        "amount": rng.randint(0, 80),
                        "in_way_to_client": rng.randint(0, 5),
                        "in_way_from_client": rng.randint(0, 3),
                        "cargo_type": "",
                    }
                )

    for stock in current_stock:
        conn.execute(
            """
            INSERT INTO stocks (
                store_id, warehouse_id, nm_id, chrt_id, amount,
                in_way_to_client, in_way_from_client, cargo_type, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            """,
            (
                store_id,
                stock["warehouse_id"],
                stock["nm_id"],
                stock["chrt_id"],
                stock["amount"],
                stock["in_way_to_client"],
                stock["in_way_from_client"],
                stock["cargo_type"],
                iso(now),
            ),
        )
    history_rng = random.Random(seed_data.STOCK_HISTORY_SEED)
    current_date = now.date()
    for stock in current_stock:
        for day in range(seed_data.STOCK_HISTORY_DAYS):
            amount = stock["amount"] if day == 0 else max(0, stock["amount"] + history_rng.randint(-4, 4))
            snapshot_date = (current_date - timedelta(days=day)).isoformat()
            conn.execute(
                """
                INSERT INTO stock_history (
                    store_id, snapshot_date, warehouse_id, nm_id, chrt_id, amount
                ) VALUES (?, ?, ?, ?, ?, ?)
                """,
                (
                    store_id,
                    snapshot_date,
                    stock["warehouse_id"],
                    stock["nm_id"],
                    stock["chrt_id"],
                    amount,
                ),
            )
    conn.commit()


def _token_expiry(now: datetime, token: dict[str, Any]) -> datetime:
    return now + timedelta(days=int(token.get("expires_in_days", TOKEN_LIFETIME_DAYS)))


def seed_profiles(conn: sqlite3.Connection, now: datetime | None = None) -> None:
    now = now or utcnow()
    for profile in STORE_PROFILES:
        conn.execute(
            """
            INSERT INTO stores (key, name, seller_name, sid, tin, country, theme, target_products, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(key) DO UPDATE SET
                name = excluded.name,
                seller_name = excluded.seller_name,
                sid = excluded.sid,
                tin = excluded.tin,
                country = excluded.country,
                theme = excluded.theme,
                target_products = excluded.target_products
            """,
            (
                profile["key"],
                profile["name"],
                profile["seller_name"],
                profile["sid"],
                profile.get("tin"),
                profile.get("country", "ru"),
                profile.get("theme"),
                int(profile.get("target_products", 0)),
                iso(now),
            ),
        )
        store = conn.execute(
            "SELECT id, sid FROM stores WHERE key = ?",
            (profile["key"],),
        ).fetchone()
        assert store is not None
        for token_spec in profile["tokens"]:
            exists = conn.execute(
                "SELECT id FROM tokens WHERE store_id = ? AND key = ?",
                (store["id"], token_spec["key"]),
            ).fetchone()
            if exists is not None:
                continue
            expires_at = _token_expiry(now, token_spec)
            token_id = str(uuid.uuid4())
            token, payload = make_token(
                sid=store["sid"],
                token_type=token_spec["token_type"],
                categories=list(token_spec["categories"]),
                read_only=bool(token_spec.get("read_only")),
                expires_at=expires_at,
                token_id=token_id,
                service_id=token_spec.get("service_id"),
                country=profile.get("country", "ru"),
            )
            conn.execute(
                """
                INSERT INTO tokens (
                    store_id, key, name, jti, token, token_type, acc, categories_mask,
                    categories, read_only, service_id, test, expires_at, created_at, active
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                """,
                (
                    store["id"],
                    token_spec["key"],
                    token_spec["name"],
                    token_id,
                    token,
                    token_spec["token_type"],
                    int(payload["acc"]),
                    int(payload["s"]),
                    json.dumps(token_spec["categories"], ensure_ascii=False),
                    int(bool(token_spec.get("read_only"))),
                    token_spec.get("service_id"),
                    int(token_spec["token_type"] == "test"),
                    iso(expires_at),
                    iso(now),
                ),
            )
    conn.execute(
        "INSERT INTO meta (key, value) VALUES ('schema_version', '4') "
        "ON CONFLICT(key) DO UPDATE SET value = excluded.value"
    )
    conn.execute(
        "INSERT INTO meta (key, value) VALUES ('stage', ?) "
        "ON CONFLICT(key) DO UPDATE SET value = excluded.value",
        (str(STAGE),),
    )
    conn.execute(
        "INSERT INTO meta (key, value) VALUES ('seeded_at', ?) "
        "ON CONFLICT(key) DO UPDATE SET value = excluded.value",
        (iso(now),),
    )
    conn.commit()


def _unlink_database(path: Path) -> None:
    for suffix in ("", "-wal", "-shm"):
        candidate = Path(str(path) + suffix)
        if candidate.exists():
            candidate.unlink()


def seed_database(path: str | Path = DEFAULT_DB_PATH, *, force: bool = False) -> None:
    target = Path(path)
    if force:
        _unlink_database(target)
    conn = connect(target)
    try:
        create_schema(conn)
        _ensure_columns(conn)
        now = utcnow()
        seed_profiles(conn, now)
        seed_home_catalog(conn, now)
        store = conn.execute("SELECT id FROM stores WHERE key = 'home'").fetchone()
        if store is not None:
            seed_activity.seed_home_activity(conn, int(store["id"]), now)
            seed_engagement.seed_home_engagement(conn, int(store["id"]), now)
    finally:
        conn.close()


def ensure_database(path: str | Path = DEFAULT_DB_PATH) -> None:
    target = Path(path)
    if not target.exists():
        seed_database(target)
        return
    conn = connect(target)
    try:
        create_schema(conn)
        _ensure_columns(conn)
        now = utcnow()
        seed_profiles(conn, now)
        seed_home_catalog(conn, now)
        store = conn.execute("SELECT id FROM stores WHERE key = 'home'").fetchone()
        if store is not None:
            seed_activity.seed_home_activity(conn, int(store["id"]), now)
            seed_engagement.seed_home_engagement(conn, int(store["id"]), now)
    finally:
        conn.close()


def reset_database(path: str | Path = DEFAULT_DB_PATH) -> None:
    target = Path(path)
    _unlink_database(target)
    seed_database(target, force=True)


def show_tokens(path: str | Path = DEFAULT_DB_PATH) -> list[dict[str, Any]]:
    conn = connect(path)
    try:
        rows = conn.execute(
            """
            SELECT tokens.*, stores.name AS store_name, stores.sid AS store_sid
            FROM tokens
            JOIN stores ON stores.id = tokens.store_id
            ORDER BY stores.id, tokens.id
            """
        ).fetchall()
    finally:
        conn.close()
    result = []
    for row in rows:
        result.append(
            {
                "store": row["store_name"],
                "sid": row["store_sid"],
                "key": row["key"],
                "name": row["name"],
                "token_type": row["token_type"],
                "read_only": bool(row["read_only"]),
                "categories": json.loads(row["categories"]),
                "expires_at": row["expires_at"],
                "token": row["token"],
            }
        )
    return result


COUNT_TABLES = [
    ("products", "cards"),
    ("prices", "prices"),
    ("warehouses", "warehouses"),
    ("stocks", "stocks"),
    ("stock_history", "stock_history"),
    ("orders", "orders"),
    ("order_feed", "order_feed"),
    ("sales", "sales"),
    ("finance_reports", "finance_reports"),
    ("finance_details", "finance_details"),
    ("finance_balance", "finance_balance"),
    ("promotion_balances", "promotion_balances"),
    ("campaigns", "campaigns"),
    ("ad_stats", "ad_stats"),
    ("feedbacks", "feedbacks"),
    ("item_ratings", "item_ratings"),
    ("seller_ratings", "seller_ratings"),
    ("return_claims", "return_claims"),
    ("report_tasks", "report_tasks"),
]


def health(path: str | Path = DEFAULT_DB_PATH) -> dict[str, Any]:
    conn = connect(path)
    try:
        meta = {
            row["key"]: row["value"]
            for row in conn.execute("SELECT key, value FROM meta").fetchall()
        }
        stores: list[dict[str, Any]] = []
        totals: dict[str, int] = {key: 0 for key, _ in COUNT_TABLES}
        for store in conn.execute("SELECT * FROM stores ORDER BY id").fetchall():
            store_id = store["id"]
            counts: dict[str, int] = {}
            for public_key, table in COUNT_TABLES:
                count = conn.execute(
                    f'SELECT COUNT(*) FROM "{table}" WHERE store_id = ?',
                    (store_id,),
                ).fetchone()[0]
                counts[public_key] = int(count)
                totals[public_key] += int(count)
            tokens = []
            for token in conn.execute(
                "SELECT * FROM tokens WHERE store_id = ? ORDER BY id",
                (store_id,),
            ).fetchall():
                expires_at = parse_datetime(token["expires_at"])
                tokens.append(
                    {
                        "key": token["key"],
                        "name": token["name"],
                        "token_type": token["token_type"],
                        "read_only": bool(token["read_only"]),
                        "categories": json.loads(token["categories"]),
                        "expires_at": token["expires_at"],
                        "expired": expires_at is None or expires_at <= utcnow(),
                    }
                )
            stores.append(
                {
                    "key": store["key"],
                    "name": store["name"],
                    "seller_name": store["seller_name"],
                    "sid": store["sid"],
                    "tin": store["tin"],
                    "country": store["country"],
                    "theme": store["theme"],
                    "target_products": store["target_products"],
                    "tokens": tokens,
                    "counts": counts,
                }
            )
    finally:
        conn.close()
    return {
        "status": "ok",
        "service": "mock-wb",
        "stage": int(meta.get("stage", STAGE)),
        "seeded_at": meta.get("seeded_at"),
        "stores": stores,
        "totals": totals,
    }


def print_tokens(path: str | Path = DEFAULT_DB_PATH) -> None:
    for item in show_tokens(path):
        categories = ", ".join(item["categories"])
        access = "read-only" if item["read_only"] else "read/write"
        print(f"Store: {item['store']} (sid {item['sid']})")
        print(
            f"  {item['key']}: {item['token_type']} / {access} / "
            f"{categories} / expires {item['expires_at']}"
        )
        print(f"  {item['token']}")
