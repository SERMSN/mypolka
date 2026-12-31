from __future__ import annotations

import base64
import csv
import io
import json
import os
import re
import secrets
import sqlite3
import sys
import zipfile
from datetime import date, datetime, timedelta, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any
from urllib.parse import parse_qs, urlparse

import db

DB_PATH = Path(os.environ.get("MOCK_OZON_DB", str(db.DEFAULT_DB_PATH)))
GRPC_CODES = {
    400: 3,
    401: 16,
    403: 7,
    404: 5,
    409: 6,
    429: 8,
    500: 13,
}

SELLER_METHODS = [
    "/v1/roles",
    "/v1/seller/info",
    "/v3/product/list",
    "/v3/product/info/list",
    "/v4/product/info/attributes",
    "/v1/product/info/description",
    "/v1/product/rating-by-sku",
    "/v2/product/pictures/info",
    "/v1/description-category/tree",
    "/v1/description-category/attribute",
    "/v5/product/info/prices",
    "/v4/product/info/stocks",
    "/v2/product/info/stocks-by-warehouse/fbs",
    "/v1/product/info/stocks-by-warehouse/fbo",
    "/v1/analytics/stocks",
    "/v1/analytics/turnover/stocks",
    "/v2/warehouse/list",
    "/v1/warehouse/ozon/list",
    "/v4/posting/fbs/list",
    "/v3/posting/fbs/get",
    "/v3/posting/fbo/list",
    "/v2/posting/fbo/get",
    "/v1/returns/list",
    "/v1/finance/accrual/types",
    "/v1/finance/accrual/by-day",
    "/v1/finance/accrual/postings",
    "/v1/finance/balance",
    "/v1/finance/cash-flow-statement/list",
    "/v2/finance/realization",
    "/v1/finance/realization/posting",
    "/v2/review/list",
    "/v1/review/comment/list",
    "/v1/review/comment/create",
    "/v2/review/info",
    "/v2/review/count",
]


def utcnow() -> datetime:
    return datetime.now(timezone.utc).replace(microsecond=0)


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


def parse_date(value: Any) -> date | None:
    if not value:
        return None
    parsed = parse_datetime(value)
    return parsed.date() if parsed else None


def iso_datetime(value: date | datetime) -> str:
    if isinstance(value, datetime):
        return value.astimezone(timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z")
    return value.isoformat()


def as_list(value: Any) -> list[Any]:
    if value is None:
        return []
    if isinstance(value, list):
        return value
    if isinstance(value, (tuple, set)):
        return list(value)
    text = str(value)
    if "," in text:
        return [part.strip() for part in text.split(",") if part.strip()]
    return [value]


def query_values(query: dict[str, list[str]], key: str) -> list[str]:
    return [item for item in query.get(key, []) if item]


def first_value(query: dict[str, list[str]], key: str, default: str | None = None) -> str | None:
    values = query_values(query, key)
    return values[0] if values else default


def cursor_encode(offset: int) -> str:
    return base64.urlsafe_b64encode(str(offset).encode()).decode()


def cursor_offset(value: Any) -> int:
    if not value:
        return 0
    try:
        decoded = base64.urlsafe_b64decode(str(value) + "===").decode()
        return max(0, int(decoded))
    except Exception:
        return 0


def page_items(items: list[Any], cursor: Any, limit: int) -> tuple[list[Any], str]:
    start = cursor_offset(cursor)
    chunk = items[start : start + limit]
    next_offset = start + len(chunk)
    return chunk, cursor_encode(next_offset) if next_offset < len(items) else ""


def parse_limit(value: Any, default: int = 100, maximum: int = 1000) -> int:
    try:
        parsed = int(value)
    except (TypeError, ValueError):
        parsed = default
    return max(1, min(maximum, parsed))


def store_row(conn: sqlite3.Connection) -> sqlite3.Row:
    row = conn.execute("SELECT * FROM store WHERE id = 1").fetchone()
    if row is None:
        raise RuntimeError("Mock Ozon store is not seeded")
    return row


def _candidate_db_paths(db_path: Path) -> list[Path]:
    return [path for path in db.store_db_paths(db_path) if path.exists()]


def _select_seller_db_path(db_path: Path, headers: Any) -> Path:
    client_id = str(headers.get("Client-Id") or "")
    api_key = str(headers.get("Api-Key") or "")

    for candidate in _candidate_db_paths(db_path):
        conn = db.connect(candidate)
        try:
            store = db.get_store(conn)
            if (
                store is not None
                and str(store["client_id"]) == client_id
                and str(store["api_key"]) == api_key
            ):
                return candidate
        finally:
            conn.close()

    return db_path


def _select_performance_db_by_client(db_path: Path, body: dict[str, Any]) -> Path:
    client_id = str(body.get("client_id") or "")

    for candidate in _candidate_db_paths(db_path):
        conn = db.connect(candidate)
        try:
            store = db.get_store(conn)
            if store is not None and str(store["performance_client_id"]) == client_id:
                return candidate
        finally:
            conn.close()

    return db_path


def _select_performance_db_by_token(db_path: Path, headers: Any) -> Path:
    for candidate in _candidate_db_paths(db_path):
        conn = db.connect(candidate)
        try:
            if performance_authenticated(conn, headers):
                return candidate
        finally:
            conn.close()

    return db_path


def seller_authenticated(conn: sqlite3.Connection, headers: Any) -> bool:
    store = store_row(conn)
    return headers.get("Client-Id") == store["client_id"] and headers.get("Api-Key") == store["api_key"]


def performance_authenticated(conn: sqlite3.Connection, headers: Any) -> bool:
    authorization = headers.get("Authorization", "")
    if not authorization.startswith("Bearer "):
        return False
    token = authorization[7:].strip()
    row = conn.execute(
        "SELECT expires_at FROM performance_tokens WHERE token = ?",
        (token,),
    ).fetchone()
    if row is None:
        return False
    expires = parse_datetime(row["expires_at"])
    return expires is not None and expires > utcnow()


def json_response(data: Any, status: int = 200, headers: dict[str, str] | None = None) -> tuple[int, str, bytes, dict[str, str]]:
    return (
        status,
        "application/json; charset=utf-8",
        json.dumps(data, ensure_ascii=False).encode("utf-8"),
        headers or {},
    )


def text_response(text: str, content_type: str = "text/csv; charset=utf-8") -> tuple[int, str, bytes, dict[str, str]]:
    return 200, content_type, text.encode("utf-8"), {}


def error_response(status: int, message: str, headers: dict[str, str] | None = None) -> tuple[int, str, bytes, dict[str, str]]:
    return json_response(
        {"code": GRPC_CODES.get(status, 2), "message": message, "details": []},
        status,
        headers,
    )


def not_found(message: str = "NOT_FOUND") -> tuple[int, str, bytes, dict[str, str]]:
    return error_response(404, message)


def money(value: float | int) -> str:
    return f"{float(value):.2f}"


def number(value: float | int) -> str:
    return f"{float(value):.2f}".replace(".", ",")


def json_loads(value: str | None, default: Any = None) -> Any:
    if not value:
        return default
    try:
        return json.loads(value)
    except json.JSONDecodeError:
        return default


def _json_attr(row: sqlite3.Row, key: str, default: Any = None) -> Any:
    return json_loads(row[key], default)


def _stock_rows(conn: sqlite3.Connection, product_id: int) -> list[sqlite3.Row]:
    return conn.execute(
        """
        SELECT s.*, w.name AS warehouse_name, w.short_name AS warehouse_short_name,
               w.scheme AS warehouse_scheme, w.cluster_id, w.cluster_name
        FROM stocks s
        JOIN warehouses w ON w.warehouse_id = s.warehouse_id
        WHERE s.product_id = ?
        ORDER BY s.scheme, s.warehouse_id
        """,
        (product_id,),
    ).fetchall()


def _product_by_id(conn: sqlite3.Connection, product_id: int) -> sqlite3.Row | None:
    return conn.execute("SELECT * FROM products WHERE product_id = ?", (product_id,)).fetchone()


def _product_by_offer(conn: sqlite3.Connection, offer_id: str) -> sqlite3.Row | None:
    return conn.execute("SELECT * FROM products WHERE offer_id = ?", (str(offer_id),)).fetchone()


def _product_by_sku(conn: sqlite3.Connection, sku: int) -> sqlite3.Row | None:
    return conn.execute("SELECT * FROM products WHERE sku = ?", (str(sku),)).fetchone()


def _products_for_ids(conn: sqlite3.Connection, product_ids: list[str], offer_ids: list[str], skus: list[str]) -> list[sqlite3.Row]:
    rows: list[sqlite3.Row] = []
    seen: set[int] = set()
    for value in product_ids:
        row = _product_by_id(conn, value) if str(value).isdigit() else None
        if row is not None and row["product_id"] not in seen:
            rows.append(row)
            seen.add(row["product_id"])
    for value in offer_ids:
        row = _product_by_offer(conn, value)
        if row is not None and row["product_id"] not in seen:
            rows.append(row)
            seen.add(row["product_id"])
    for value in skus:
        row = _product_by_sku(conn, value) if str(value).isdigit() else None
        if row is not None and row["product_id"] not in seen:
            rows.append(row)
            seen.add(row["product_id"])
    return rows


def _product_rows(conn: sqlite3.Connection, filters: dict[str, Any]) -> list[sqlite3.Row]:
    rows = conn.execute("SELECT * FROM products ORDER BY product_id").fetchall()
    product_ids = [str(value) for value in as_list(filters.get("product_id"))]
    offer_ids = [str(value) for value in as_list(filters.get("offer_id") or filters.get("offer_ids"))]
    skus = [str(value) for value in as_list(filters.get("skus") or filters.get("sku"))]
    if product_ids or offer_ids or skus:
        return _products_for_ids(conn, product_ids, offer_ids, skus)
    visibility = str(filters.get("visibility") or "ALL").upper()
    if visibility == "ARCHIVED":
        return [row for row in rows if row["archived"]]
    if visibility == "VISIBLE":
        return [row for row in rows if not row["archived"] and row["visibility"] == "VISIBLE"]
    if visibility == "INVISIBLE":
        return [row for row in rows if not row["archived"] and row["visibility"] == "INVISIBLE"]
    if visibility == "ALL":
        return [row for row in rows if not row["archived"]]
    return [row for row in rows if not row["archived"]]


def _product_info_item(conn: sqlite3.Connection, row: sqlite3.Row) -> dict[str, Any]:
    stock_rows = _stock_rows(conn, row["product_id"])
    by_scheme: dict[str, dict[str, Any]] = {}
    for stock in stock_rows:
        scheme = str(stock["scheme"]).upper()
        bucket = by_scheme.setdefault(scheme, {"present": 0, "reserved": 0, "warehouse_ids": []})
        bucket["present"] += int(stock["present"])
        bucket["reserved"] += int(stock["reserved"])
        bucket["warehouse_ids"].append(int(stock["warehouse_id"]))
    stock_objects = [
        {
            "present": values["present"],
            "reserved": values["reserved"],
            "shipment_type": "SHIPMENT_TYPE_GENERAL",
            "sku": int(row["sku"]),
            "source": scheme,
            "warehouse_ids": values["warehouse_ids"],
        }
        for scheme, values in by_scheme.items()
    ]
    has_stock = any(values["present"] > 0 for values in by_scheme.values())
    ratings = _json_attr(row, "rating_groups_json", [])
    images = _json_attr(row, "images_json", [])
    barcodes = _json_attr(row, "barcodes_json", [])
    return {
        "id": row["product_id"],
        "offer_id": row["offer_id"],
        "sku": row["sku"],
        "name": row["name"],
        "images": images,
        "primary_image": images[:1],
        "images360": [],
        "barcodes": barcodes,
        "description_category_id": row["category_id"],
        "type_id": row["type_id"],
        "commissions": [
            {
                "delivery_amount": 95,
                "percent": 15,
                "return_amount": 0,
                "sale_schema": "FBO",
                "value": round(float(row["price"]) * 0.15, 2),
            },
            {
                "delivery_amount": 80,
                "percent": 15,
                "return_amount": 0,
                "sale_schema": "FBS",
                "value": round(float(row["price"]) * 0.15, 2),
            },
        ],
        "price": str(row["price"]),
        "old_price": str(row["old_price"]),
        "min_price": str(row["min_price"]),
        "stocks": {"has_stock": has_stock, "stocks": stock_objects},
        "statuses": {
            "is_created": True,
            "moderate_status": "approved",
            "status": row["status"],
            "status_name": "Активен",
            "validation_status": "valid",
            "status_updated_at": row["updated_at"],
        },
        "visibility_details": {
            "has_price": True,
            "has_stock": has_stock,
            "has_fbo_stocks": any(scheme == "FBO" and values["present"] > 0 for scheme, values in by_scheme.items()),
            "has_fbs_stocks": any(scheme == "FBS" and values["present"] > 0 for scheme, values in by_scheme.items()),
        },
        "availabilities": [
            {"availability": "AVAILABLE" if values["present"] > 0 else "UNAVAILABLE", "sku": row["sku"], "source": scheme}
            for scheme, values in by_scheme.items()
        ],
        "is_archived": bool(row["archived"]),
        "is_autoarchived": False,
        "is_discounted": False,
        "is_kgt": False,
        "is_prepayment_allowed": True,
        "is_super": False,
        "created_at": row["created_at"],
        "updated_at": row["updated_at"],
        "rating": row["rating"],
        "rating_groups": ratings,
        "vat": "20%",
        "volume_weight": 0.5,
        "has_fbo_stocks": any(scheme == "FBO" and values["present"] > 0 for scheme, values in by_scheme.items()),
        "has_fbs_stocks": any(scheme == "FBS" and values["present"] > 0 for scheme, values in by_scheme.items()),
    }


def _product_list_item(conn: sqlite3.Connection, row: sqlite3.Row) -> dict[str, Any]:
    stock_rows = _stock_rows(conn, row["product_id"])
    fbo = sum(int(stock["present"]) for stock in stock_rows if stock["scheme"] == "fbo")
    fbs = sum(int(stock["present"]) for stock in stock_rows if stock["scheme"] == "fbs")
    return {
        "product_id": row["product_id"],
        "offer_id": row["offer_id"],
        "sku": row["sku"],
        "has_fbo_stocks": fbo > 0,
        "has_fbs_stocks": fbs > 0,
        "archived": bool(row["archived"]),
        "is_discounted": False,
        "quants": [],
    }


def _product_attributes_item(row: sqlite3.Row) -> dict[str, Any]:
    images = _json_attr(row, "images_json", [])
    barcodes = _json_attr(row, "barcodes_json", [])
    return {
        "id": row["product_id"],
        "barcode": barcodes[0] if barcodes else "",
        "barcodes": barcodes,
        "name": row["name"],
        "offer_id": row["offer_id"],
        "sku": str(row["sku"]),
        "type_id": row["type_id"],
        "description_category_id": row["category_id"],
        "height": 120,
        "depth": 220,
        "width": 140,
        "dimension_unit": "mm",
        "weight": 500,
        "weight_unit": "g",
        "primary_image": images[0] if images else "",
        "images": images,
        "pdf_list": [],
        "attributes": _json_attr(row, "attributes_json", []),
        "attributes_with_defaults": [],
        "complex_attributes": [],
        "color_image": "",
        "model_info": {"count": 1, "model_id": row["product_id"]},
    }


def _product_description_item(row: sqlite3.Row) -> dict[str, Any]:
    return {
        "id": row["product_id"],
        "offer_id": row["offer_id"],
        "name": row["name"],
        "description": row["description"],
    }


def _product_rating_item(row: sqlite3.Row) -> dict[str, Any]:
    return {
        "sku": row["sku"],
        "rating": row["rating"],
        "groups": _json_attr(row, "rating_groups_json", []),
    }


def _product_pictures_item(row: sqlite3.Row) -> dict[str, Any]:
    images = _json_attr(row, "images_json", [])
    return {
        "product_id": row["product_id"],
        "primary_photo": images[:1],
        "photo": images,
        "color_photo": [],
        "photo_360": [],
        "errors": [],
    }


def _product_price_item(row: sqlite3.Row) -> dict[str, Any]:
    price = float(row["price"])
    old_price = float(row["old_price"])
    return {
        "product_id": row["product_id"],
        "offer_id": row["offer_id"],
        "price": {
            "currency_code": db.CURRENCY,
            "auto_action_enabled": False,
            "auto_add_to_ozon_actions_list_enabled": False,
            "min_price": row["min_price"],
            "net_price": row["net_price"],
            "old_price": old_price,
            "price": price,
            "retail_price": price,
            "vat": 20,
        },
        "price_indexes": {
            "color_index": "GREEN",
            "external_index_data": {
                "min_price": round(price * 0.98, 2),
                "min_price_currency": db.CURRENCY,
                "price_index_value": 96,
            },
            "ozon_index_data": {
                "min_price": round(price * 0.97, 2),
                "min_price_currency": db.CURRENCY,
                "price_index_value": 94,
            },
            "self_marketplaces_index_data": {
                "min_price": round(price * 0.99, 2),
                "min_price_currency": db.CURRENCY,
                "price_index_value": 98,
            },
        },
        "acquiring": 1.5,
        "commissions": {
            "fbo_deliv_to_customer_amount": 95,
            "fbo_direct_flow_trans_max_amount": 20,
            "fbo_direct_flow_trans_min_amount": 10,
            "fbo_return_flow_amount": 20,
            "fbs_deliv_to_customer_amount": 80,
            "fbs_direct_flow_trans_max_amount": 20,
            "fbs_direct_flow_trans_min_amount": 10,
            "fbs_first_mile_max_amount": 15,
            "fbs_first_mile_min_amount": 10,
            "fbs_return_flow_amount": 20,
            "sales_percent_fbo": 15,
            "sales_percent_fbs": 15,
            "sales_percent_rfbs": 15,
            "sales_percent_fbp": 15,
        },
        "marketing_actions": {
            "actions": [],
            "current_period_from": row["created_at"],
            "current_period_to": row["updated_at"],
            "ozon_actions_exist": False,
        },
        "volume_weight": 0.5,
    }


def _product_stock_item(conn: sqlite3.Connection, row: sqlite3.Row) -> dict[str, Any]:
    stock_rows = _stock_rows(conn, row["product_id"])
    by_scheme: dict[str, dict[str, Any]] = {}
    for stock in stock_rows:
        scheme = str(stock["scheme"])
        bucket = by_scheme.setdefault(scheme, {"present": 0, "reserved": 0, "warehouse_ids": []})
        bucket["present"] += int(stock["present"])
        bucket["reserved"] += int(stock["reserved"])
        bucket["warehouse_ids"].append(int(stock["warehouse_id"]))
    return {
        "offer_id": row["offer_id"],
        "product_id": row["product_id"],
        "stocks": [
            {
                "present": values["present"],
                "reserved": values["reserved"],
                "shipment_type": "SHIPMENT_TYPE_GENERAL",
                "sku": row["sku"],
                "type": scheme,
                "warehouse_ids": values["warehouse_ids"],
            }
            for scheme, values in by_scheme.items()
        ],
    }


def _stock_warehouse_rows(conn: sqlite3.Connection, scheme: str, offer_ids: list[str], skus: list[str]) -> list[sqlite3.Row]:
    rows = conn.execute(
        """
        SELECT s.*, p.offer_id, p.product_id, p.sku AS product_sku, w.name AS warehouse_name
        FROM stocks s
        JOIN products p ON p.product_id = s.product_id
        JOIN warehouses w ON w.warehouse_id = s.warehouse_id
        WHERE s.scheme = ?
        ORDER BY p.product_id, s.warehouse_id
        """,
        (scheme,),
    ).fetchall()
    if offer_ids:
        filter_set = {str(value) for value in offer_ids}
        rows = [row for row in rows if str(row["offer_id"]) in filter_set]
    if skus:
        sku_set = {str(value) for value in skus}
        rows = [row for row in rows if str(row["product_sku"]) in sku_set]
    return rows


def _analytics_stock_rows(conn: sqlite3.Connection, skus: list[str], warehouse_ids: list[str]) -> list[sqlite3.Row]:
    rows = conn.execute(
        """
        SELECT s.*, p.offer_id, p.product_id, p.name AS product_name, p.sku AS product_sku, p.rating,
               w.name AS warehouse_name, w.cluster_id, w.cluster_name
        FROM stocks s
        JOIN products p ON p.product_id = s.product_id
        JOIN warehouses w ON w.warehouse_id = s.warehouse_id
        WHERE s.scheme = 'fbo'
        ORDER BY p.product_id, s.warehouse_id
        """
    ).fetchall()
    if skus:
        sku_set = {str(value) for value in skus}
        rows = [row for row in rows if str(row["product_sku"]) in sku_set]
    if warehouse_ids:
        wh_set = {str(value) for value in warehouse_ids}
        rows = [row for row in rows if str(row["warehouse_id"]) in wh_set]
    return rows


def _turnover_grade(idc: float) -> str:
    if idc <= 0:
        return "UNSPECIFIED"
    if idc <= 28:
        return "DEFICIT"
    if idc <= 60:
        return "POPULAR"
    return "TURNOVER_GRADE_NONE"


def _posting_payload(row: sqlite3.Row) -> dict[str, Any]:
    return json_loads(row["payload_json"], {}) or {}


def _posting_response(payload: dict[str, Any], with_fields: dict[str, Any] | None) -> dict[str, Any]:
    result = json.loads(json.dumps(payload, ensure_ascii=False))
    with_fields = with_fields or {}
    if not with_fields.get("financial_data"):
        result.pop("financial_data", None)
    if not with_fields.get("analytics_data"):
        result.pop("analytics_data", None)
    if not with_fields.get("barcodes"):
        result.pop("barcodes", None)
    if not with_fields.get("legal_info"):
        result.pop("legal_info", None)
    return result


def _posting_list(conn: sqlite3.Connection, scheme: str, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    filters = body.get("filter") or {}
    rows = conn.execute(
        "SELECT * FROM postings WHERE scheme = ? ORDER BY in_process_at, posting_number",
        (scheme,),
    ).fetchall()
    since = parse_datetime(filters.get("since"))
    to = parse_datetime(filters.get("to"))
    last_changed = filters.get("last_changed_status_date") or {}
    changed_since = parse_datetime(last_changed.get("from")) if isinstance(last_changed, dict) else None
    changed_to = parse_datetime(last_changed.get("to")) if isinstance(last_changed, dict) else None
    statuses = {str(value) for value in as_list(filters.get("statuses"))}
    order_numbers = {str(value) for value in as_list(filters.get("order_numbers"))}
    posting_numbers = {str(value) for value in as_list(filters.get("posting_numbers"))}
    order_id = filters.get("order_id")
    warehouse_ids = {str(value) for value in as_list(filters.get("warehouse_ids"))}

    def keep(row: sqlite3.Row) -> bool:
        timestamp = parse_datetime(row["in_process_at"])
        if since and timestamp and timestamp < since:
            return False
        if to and timestamp and timestamp > to:
            return False
        updated = parse_datetime(row["updated_at"])
        if changed_since and updated and updated < changed_since:
            return False
        if changed_to and updated and updated > changed_to:
            return False
        if statuses and row["status"] not in statuses:
            return False
        if order_numbers and row["order_number"] not in order_numbers:
            return False
        if posting_numbers and row["posting_number"] not in posting_numbers:
            return False
        if order_id is not None and str(row["order_id"]) != str(order_id):
            return False
        if warehouse_ids:
            payload = _posting_payload(row)
            warehouses = {
                str((payload.get("analytics_data") or {}).get("warehouse_id")),
                str((payload.get("delivery_method") or {}).get("warehouse_id")),
            }
            if not (warehouses & warehouse_ids):
                return False
        return True

    rows = [row for row in rows if keep(row)]
    descending = str(body.get("sort_dir") or "DESC").upper() == "DESC"
    rows.sort(key=lambda row: row["in_process_at"], reverse=descending)
    limit = parse_limit(body.get("limit"), default=100, maximum=100)
    chunk, next_cursor = page_items(rows, body.get("cursor"), limit)
    with_fields = body.get("with") or {}
    postings = [_posting_response(_posting_payload(row), with_fields) for row in chunk]
    return json_response(
        {
            "cursor": next_cursor,
            "has_next": bool(next_cursor),
            "postings": postings,
        }
    )


def _posting_get(conn: sqlite3.Connection, scheme: str, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    posting_number = str(body.get("posting_number") or "")
    if not posting_number:
        return error_response(400, "posting_number is required")
    row = conn.execute(
        "SELECT * FROM postings WHERE scheme = ? AND posting_number = ?",
        (scheme, posting_number),
    ).fetchone()
    if row is None:
        return not_found("POSTING_NOT_FOUND")
    return json_response({"result": _posting_response(_posting_payload(row), body.get("with") or {})})


def _returns_list(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    filters = body.get("filter") or {}
    rows = conn.execute("SELECT * FROM returns ORDER BY return_date DESC, return_id").fetchall()
    posting_numbers = {str(value) for value in as_list(filters.get("posting_numbers"))}
    return_schema = str(filters.get("return_schema") or "").upper()
    order_id = filters.get("order_id")
    visual_status_name = filters.get("visual_status_name")
    compensation_status_id = filters.get("compensation_status_id")
    date_filters = [
        ("logistic_return_date", "return_date"),
        ("storage_tariffication_start_date", "storage_tariffication_start_date"),
        ("visual_status_change_moment", "visual_change_moment"),
    ]
    active_date_filter = None
    for key, column in date_filters:
        if isinstance(filters.get(key), dict):
            active_date_filter = (filters[key], column)
            break

    def keep(row: sqlite3.Row) -> bool:
        payload = json_loads(row["payload_json"], {}) or {}
        if posting_numbers and row["posting_number"] not in posting_numbers:
            return False
        if return_schema and row["scheme"] != return_schema:
            return False
        if order_id is not None and str(payload.get("order_id")) != str(order_id):
            return False
        if visual_status_name is not None:
            visual = ((payload.get("visual") or {}).get("status") or {})
            if str(visual.get("sys_name")) != str(visual_status_name):
                return False
        if compensation_status_id is not None:
            status = ((payload.get("compensation_status") or {}).get("status") or {})
            if str(status.get("id")) != str(compensation_status_id):
                return False
        if active_date_filter:
            window, column = active_date_filter
            value = parse_datetime(row[column])
            start = parse_datetime(window.get("time_from"))
            end = parse_datetime(window.get("time_to"))
            if start and value and value < start:
                return False
            if end and value and value > end:
                return False
        return True

    rows = [row for row in rows if keep(row)]
    limit = parse_limit(body.get("limit"), default=500, maximum=500)
    offset = int(body.get("last_id") or 0)
    chunk = rows[offset : offset + limit]
    next_offset = offset + len(chunk)
    return json_response(
        {
            "returns": [json_loads(row["payload_json"], {}) for row in chunk],
            "has_next": next_offset < len(rows),
        }
    )


def _finance_types(conn: sqlite3.Connection) -> tuple[int, str, bytes, dict[str, str]]:
    rows = conn.execute("SELECT * FROM finance_types ORDER BY type_id").fetchall()
    return json_response(
        {"accrual_types": [{"id": row["type_id"], "name": row["name"], "description": row["description"]} for row in rows]}
    )


def _finance_rows(conn: sqlite3.Connection, date_from: date | None = None, date_to: date | None = None) -> list[sqlite3.Row]:
    query = "SELECT * FROM finance_accruals"
    params: list[Any] = []
    clauses = []
    if date_from:
        clauses.append("accrual_date >= ?")
        params.append(date_from.isoformat())
    if date_to:
        clauses.append("accrual_date <= ?")
        params.append(date_to.isoformat())
    if clauses:
        query += " WHERE " + " AND ".join(clauses)
    query += " ORDER BY accrual_date, accrual_id"
    return conn.execute(query, params).fetchall()


def _finance_by_day(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    value = parse_date(body.get("date"))
    if value is None:
        return error_response(400, "date is required")
    rows = conn.execute(
        "SELECT * FROM finance_accruals WHERE accrual_date = ? ORDER BY accrual_id",
        (value.isoformat(),),
    ).fetchall()
    postings: dict[str, list[sqlite3.Row]] = {}
    non_items: list[sqlite3.Row] = []
    for row in rows:
        if row["accrual_category"] == "POSTING" and row["posting_number"]:
            postings.setdefault(row["posting_number"], []).append(row)
        else:
            non_items.append(row)

    accruals: list[dict[str, Any]] = []
    for posting_number, group in sorted(postings.items(), key=lambda pair: pair[1][0]["accrual_id"]):
        posting_row = conn.execute(
            "SELECT scheme FROM postings WHERE posting_number = ?",
            (posting_number,),
        ).fetchone()
        scheme = posting_row["scheme"] if posting_row else "fbs"
        products: dict[int, dict[str, Any]] = {}
        item_fees: dict[int, list[dict[str, Any]]] = {}
        total = 0.0
        for row in group:
            total += float(row["amount"])
            sku = row["sku"]
            if sku is None:
                continue
            bucket = products.setdefault(
                sku,
                {
                    "sku": sku,
                    "commission": {"amount": 0.0, "currency": db.CURRENCY},
                    "delivery": {"amount": 0.0, "currency": db.CURRENCY},
                },
            )
            if row["type_id"] == 2:
                bucket["commission"]["amount"] += float(row["amount"])
            if row["type_id"] == 3:
                bucket["delivery"]["amount"] += float(row["amount"])
            if row["type_id"] not in {1, 2, 3}:
                item_fees.setdefault(sku, []).append(
                    {
                        "accrued": {"amount": money(float(row["amount"])), "currency": db.CURRENCY},
                        "type_id": row["type_id"],
                    }
                )
        accruals.append(
            {
                "accrual_id": int(group[0]["accrual_id"]),
                "date": value.isoformat(),
                "unit_number": posting_number,
                "accrued_category": "POSTING",
                "total_amount": {"amount": money(total), "currency": db.CURRENCY},
                "posting": {
                    "delivery_schema": "FBS" if scheme == "fbs" else "FBO",
                    "delivery_speed": 1,
                    "products": [
                        {
                            "sku": sku,
                            "commission": {
                                "amount": money(bucket["commission"]["amount"]),
                                "currency": db.CURRENCY,
                            },
                            "delivery": {
                                "amount": money(bucket["delivery"]["amount"]),
                                "currency": db.CURRENCY,
                            },
                        }
                        for sku, bucket in sorted(products.items())
                    ],
                },
                "item_fees": {
                    "fees": [
                        {"sku": sku, "fees": fees}
                        for sku, fees in sorted(item_fees.items())
                    ]
                },
            }
        )
    for row in non_items:
        accruals.append(
            {
                "accrual_id": int(row["accrual_id"]),
                "date": value.isoformat(),
                "unit_number": row["unit_number"] or "",
                "accrued_category": "NON_ITEM",
                "total_amount": {"amount": money(float(row["amount"])), "currency": db.CURRENCY},
                "non_item_fee": {
                    "accrued": {"amount": money(float(row["amount"])), "currency": db.CURRENCY},
                    "type_id": row["type_id"],
                },
            }
        )
    accruals.sort(key=lambda item: item["accrual_id"])
    return json_response({"accruals": accruals, "last_id": ""})


def _finance_postings(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    posting_numbers = [str(value) for value in as_list(body.get("posting_numbers"))]
    if not posting_numbers:
        return error_response(400, "posting_numbers is required")
    result = []
    for posting_number in posting_numbers:
        rows = conn.execute(
            "SELECT * FROM finance_accruals WHERE posting_number = ? ORDER BY accrual_id",
            (posting_number,),
        ).fetchall()
        result.append(
            {
                "posting_number": posting_number,
                "accruals": [
                    {
                        "accrual_date": row["accrual_date"],
                        "accrued": {"amount": money(float(row["amount"])), "currency": db.CURRENCY},
                        "quantity": row["quantity"],
                        "seller_price": (
                            {"amount": money(float(row["seller_price"])), "currency": db.CURRENCY}
                            if row["seller_price"] is not None
                            else None
                        ),
                        "sku": row["sku"],
                        "type_id": row["type_id"],
                    }
                    for row in rows
                ],
            }
        )
    return json_response({"posting_accruals": result})


def _finance_balance(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    date_from = parse_date(body.get("date_from"))
    date_to = parse_date(body.get("date_to"))
    if date_from is None:
        today = utcnow().date()
        date_from = today.replace(day=1)
    if date_to is None:
        date_to = utcnow().date()
    if date_from > date_to:
        return error_response(400, "date_from must be before date_to")
    rows = _finance_rows(conn, date_from, date_to)
    totals: dict[int, float] = {}
    for row in rows:
        totals[int(row["type_id"])] = totals.get(int(row["type_id"]), 0.0) + float(row["amount"])
    sales = totals.get(1, 0.0)
    commission = totals.get(2, 0.0)
    delivery = totals.get(3, 0.0)
    storage = totals.get(4, 0.0)
    returns = totals.get(5, 0.0)
    penalty = totals.get(6, 0.0)
    payout = totals.get(7, 0.0)
    adjustment = totals.get(8, 0.0)
    acquiring = totals.get(9, 0.0)
    other = totals.get(10, 0.0)
    services = []
    for name, value in [
        ("Логистика", delivery),
        ("Хранение", storage),
        ("Эквайринг", acquiring),
        ("Штраф", penalty),
        ("Корректировка", adjustment),
        ("Прочие услуги", other),
    ]:
        if abs(value) > 0.0001:
            services.append({"amount": {"currency_code": db.CURRENCY, "value": round(abs(value), 2)}, "name": name})
    accrued = round(sum(totals.values()), 2)
    payments = [{"currency_code": db.CURRENCY, "value": round(abs(payout), 2)}] if abs(payout) > 0.0001 else []
    response = {
        "cashflows": {
            "sales": {
                "amount": {"currency_code": db.CURRENCY, "value": round(sales, 2)},
                "amount_details": {
                    "partner_programs": {"value": 0},
                    "points_for_discounts": "0",
                    "revenue": {"currency_code": db.CURRENCY, "value": round(sales, 2)},
                },
                "fee": {"currency_code": db.CURRENCY, "value": round(abs(commission), 2)},
            },
            "returns": {
                "amount": {"currency_code": db.CURRENCY, "value": round(abs(returns), 2)},
                "amount_details": {
                    "partner_programs": {"value": 0},
                    "points_for_discounts": "0",
                    "revenue": {"currency_code": db.CURRENCY, "value": round(abs(returns), 2)},
                },
                "fee": {"currency_code": db.CURRENCY, "value": 0},
            },
            "services": services,
        },
        "total": {
            "opening_balance": {"currency_code": db.CURRENCY, "value": 0},
            "closing_balance": {"currency_code": db.CURRENCY, "value": accrued},
            "accrued": {"currency_code": db.CURRENCY, "value": accrued},
            "payments": payments,
        },
    }
    return json_response(response)


def _finance_cash_flow(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    date_filter = body.get("date") or {}
    date_from = parse_date(date_filter.get("from")) if isinstance(date_filter, dict) else None
    date_to = parse_date(date_filter.get("to")) if isinstance(date_filter, dict) else None
    if date_from is None or date_to is None:
        today = utcnow().date()
        date_from = today.replace(day=1)
        date_to = today
    if date_from > date_to:
        return error_response(400, "date.from must be before date.to")
    rows = _finance_rows(conn, date_from, date_to)
    totals: dict[int, float] = {}
    for row in rows:
        totals[int(row["type_id"])] = totals.get(int(row["type_id"]), 0.0) + float(row["amount"])
    orders_amount = totals.get(1, 0.0)
    returns_amount = abs(totals.get(5, 0.0))
    commission_amount = abs(totals.get(2, 0.0))
    services_amount = abs(sum(totals.get(type_id, 0.0) for type_id in [4, 6, 8, 9, 10]))
    logistics_amount = abs(totals.get(3, 0.0))
    payments = abs(totals.get(7, 0.0))
    response = {
        "result": {
            "cash_flows": [
                {
                    "period": {
                        "begin": date_from.isoformat(),
                        "end": date_to.isoformat(),
                        "id": 1,
                    },
                    "orders_amount": round(orders_amount, 2),
                    "returns_amount": round(returns_amount, 2),
                    "commission_amount": round(commission_amount, 2),
                    "services_amount": round(services_amount, 2),
                    "item_delivery_and_return_amount": round(logistics_amount, 2),
                    "currency_code": db.CURRENCY,
                }
            ],
            "details": {
                "begin_balance_amount": 0,
                "end_balance_amount": round(sum(totals.values()), 2),
                "invoice_transfer": round(payments, 2),
                "loan": 0,
                "payments": {"currency_code": db.CURRENCY, "payment": round(payments, 2)},
                "period": {
                    "begin": date_from.isoformat(),
                    "end": date_to.isoformat(),
                    "id": 1,
                },
                "delivery": {"total": round(logistics_amount, 2), "amount": round(orders_amount, 2)},
                "return": {"total": round(returns_amount, 2), "amount": round(returns_amount, 2)},
                "services": {"total": round(services_amount, 2), "items": []},
                "others": {"total": 0, "items": []},
            },
            "page_count": 1,
        }
    }
    return json_response(response)


def _review_payload(conn: sqlite3.Connection, row: sqlite3.Row) -> dict[str, Any]:
    payload = json_loads(row["payload_json"], {}) or {}
    comments = conn.execute("SELECT COUNT(*) FROM review_comments WHERE review_id = ?", (row["review_id"],)).fetchone()[0]
    payload["comments_amount"] = comments
    return payload


def _review_list(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    filters = body.get("filters") or {}
    rows = conn.execute("SELECT * FROM reviews ORDER BY published_at DESC, review_id").fetchall()
    published_from = parse_datetime(filters.get("published_from"))
    published_to = parse_datetime(filters.get("published_to"))
    status = str(filters.get("status") or "ALL").upper()
    skus = {str(value) for value in as_list(filters.get("skus"))}
    order_status = str(filters.get("order_status") or "ALL").upper()

    def keep(row: sqlite3.Row) -> bool:
        payload = json_loads(row["payload_json"], {}) or {}
        timestamp = parse_datetime(row["published_at"])
        if published_from and timestamp and timestamp < published_from:
            return False
        if published_to and timestamp and timestamp > published_to:
            return False
        if status != "ALL" and row["status"] != status:
            return False
        if skus and str(row["sku"]) not in skus:
            return False
        if order_status != "ALL" and payload.get("order_status") != order_status:
            return False
        return True

    rows = [row for row in rows if keep(row)]
    descending = str(body.get("sort_dir") or "DESC").upper() == "DESC"
    rows.sort(key=lambda row: row["published_at"], reverse=descending)
    limit = parse_limit(body.get("limit"), default=50, maximum=200)
    chunk, next_cursor = page_items(rows, body.get("last_id"), limit)
    return json_response(
        {
            "has_next": bool(next_cursor),
            "last_id": next_cursor,
            "reviews": [_review_payload(conn, row) for row in chunk],
        }
    )


def _review_comments_list(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    filters = body.get("filter") or {}
    review_id = body.get("review_id")
    rows = conn.execute(
        """
        SELECT c.*, r.sku AS review_sku, r.published_at AS review_published_at
        FROM review_comments c
        JOIN reviews r ON r.review_id = c.review_id
        ORDER BY c.published_at ASC, c.comment_id
        """
    ).fetchall()
    published_from = parse_datetime(filters.get("published_from"))
    published_to = parse_datetime(filters.get("published_to"))
    sku = str(filters.get("sku")) if filters.get("sku") is not None else None
    if review_id:
        rows = [row for row in rows if row["review_id"] == str(review_id)]
    if sku:
        rows = [row for row in rows if str(row["review_sku"]) == sku]
    filtered = []
    for row in rows:
        timestamp = parse_datetime(row["published_at"])
        if published_from and timestamp and timestamp < published_from:
            continue
        if published_to and timestamp and timestamp > published_to:
            continue
        filtered.append(row)
    descending = str(body.get("sort_dir") or "ASC").upper() == "DESC"
    filtered.sort(key=lambda row: row["published_at"], reverse=descending)
    limit = parse_limit(body.get("limit"), default=100, maximum=100)
    if limit < 20:
        limit = 20
    offset = max(0, int(body.get("offset") or 0))
    chunk = filtered[offset : offset + limit]
    return json_response(
        {
            "comments": [json_loads(row["payload_json"], {}) for row in chunk],
            "offset": offset + len(chunk),
        }
    )


def _review_comment_create(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    review_id = str(body.get("review_id") or "")
    text = str(body.get("text") or "").strip()
    if not review_id or not text:
        return error_response(400, "review_id and text are required")
    review = conn.execute("SELECT * FROM reviews WHERE review_id = ?", (review_id,)).fetchone()
    if review is None:
        return not_found("REVIEW_NOT_FOUND")
    comment_id = f"RC-{secrets.token_hex(8)}"
    now = iso_datetime(utcnow())
    payload = {
        "id": comment_id,
        "deviation_reason": "",
        "dislikes_amount": 0,
        "is_official": False,
        "is_owner": True,
        "is_published": True,
        "is_rejected": False,
        "likes_amount": 0,
        "parent_comment_id": str(body.get("parent_comment_id") or ""),
        "published_at": now,
        "text": text,
    }
    conn.execute(
        """
        INSERT INTO review_comments (comment_id, review_id, published_at, is_owner, payload_json)
        VALUES (?, ?, ?, ?, ?)
        """,
        (comment_id, review_id, now, 1, json.dumps(payload, ensure_ascii=False)),
    )
    if body.get("mark_review_as_processed"):
        row_payload = json_loads(review["payload_json"], {}) or {}
        row_payload["status"] = "PROCESSED"
        conn.execute(
            "UPDATE reviews SET status = ?, payload_json = ? WHERE review_id = ?",
            ("PROCESSED", json.dumps(row_payload, ensure_ascii=False), review_id),
        )
    else:
        row_payload = json_loads(review["payload_json"], {}) or {}
        row_payload["comments_amount"] = int(row_payload.get("comments_amount") or 0) + 1
        conn.execute(
            "UPDATE reviews SET payload_json = ? WHERE review_id = ?",
            (json.dumps(row_payload, ensure_ascii=False), review_id),
        )
    conn.commit()
    return json_response({"comment_id": comment_id})


def _review_info(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    review_id = str(body.get("review_id") or "")
    row = conn.execute("SELECT * FROM reviews WHERE review_id = ?", (review_id,)).fetchone()
    if row is None:
        return not_found("REVIEW_NOT_FOUND")
    payload = _review_payload(conn, row)
    payload.update(
        {
            "photos": [],
            "videos": [],
            "photos_amount": int(payload.get("photos_amount") or 0),
            "videos_amount": int(payload.get("videos_amount") or 0),
        }
    )
    return json_response(payload)


def _review_count(conn: sqlite3.Connection) -> tuple[int, str, bytes, dict[str, str]]:
    counts = {"new": 0, "viewed": 0, "processed": 0, "total": 0}
    for row in conn.execute("SELECT status, COUNT(*) AS count FROM reviews GROUP BY status").fetchall():
        key = str(row["status"]).lower()
        if key in counts:
            counts[key] = int(row["count"])
        counts["total"] += int(row["count"])
    return json_response(counts)


def _review_available(store: sqlite3.Row) -> bool:
    return bool(store["subscription_premium"]) or str(store["subscription_type"]).upper() in {
        "PREMIUM_PRO",
        "PREMIUM_PLUS",
        "PREMIUM",
    }


def _realization_header(conn: sqlite3.Connection, month: int, year: int) -> dict[str, Any]:
    store = store_row(conn)
    start = date(year, month, 1)
    if month == 12:
        end = date(year + 1, 1, 1) - timedelta(days=1)
    else:
        end = date(year, month + 1, 1) - timedelta(days=1)
    return {
        "contract_date": "2025-01-01",
        "contract_number": "MOCK-001",
        "currency_sys_name": db.CURRENCY,
        "doc_date": utcnow().date().isoformat(),
        "number": f"REAL-{year}-{month:02d}",
        "payer_inn": store["inn"],
        "payer_kpp": "000000000",
        "payer_name": store["company_name"],
        "receiver_inn": "7700000000",
        "receiver_kpp": "770000000",
        "receiver_name": "ООО «Озон Маркетплейс»",
        "start_date": start.isoformat(),
        "stop_date": end.isoformat(),
    }


def _realization_rows(conn: sqlite3.Connection, month: int, year: int) -> list[dict[str, Any]]:
    start = date(year, month, 1)
    end = date(year + 1, 1, 1) - timedelta(days=1) if month == 12 else date(year, month + 1, 1) - timedelta(days=1)
    rows = conn.execute(
        """
        SELECT p.*
        FROM postings p
        WHERE p.status = 'delivered' AND substr(p.in_process_at, 1, 10) BETWEEN ? AND ?
        ORDER BY p.in_process_at
        """,
        (start.isoformat(), end.isoformat()),
    ).fetchall()
    result: list[dict[str, Any]] = []
    row_number = 0
    for posting_row in rows:
        payload = _posting_payload(posting_row)
        for item in payload.get("financial_data", {}).get("products", []):
            row_number += 1
            sku = item["product_id"]
            product = _product_by_sku(conn, sku)
            result.append(
                {
                    "row_number": row_number,
                    "commission_ratio": 0.15,
                    "delivery_commission": {
                        "amount": float(item.get("price", 0)),
                        "bonus": 0,
                        "commission": float(item.get("commission", {}).get("amount", 0)),
                        "compensation": 0,
                        "price_per_instance": float(item.get("price", 0)),
                        "quantity": int(item.get("quantity", 1)),
                        "standard_fee": float(item.get("commission", {}).get("percent", 0)),
                        "bank_coinvestment": 0,
                        "stars": 0,
                        "pick_up_point_coinvestment": 0,
                        "total": float(item.get("payout", 0)),
                    },
                    "item": {
                        "barcode": (json_loads(product["barcodes_json"], []) or [""])[0] if product else "",
                        "name": product["name"] if product else str(sku),
                        "offer_id": product["offer_id"] if product else "",
                        "sku": sku,
                    },
                    "return_commission": {
                        "amount": 0,
                        "bonus": 0,
                        "commission": 0,
                        "compensation": 0,
                        "price_per_instance": 0,
                        "quantity": 0,
                        "standard_fee": 0,
                        "bank_coinvestment": 0,
                        "stars": 0,
                        "pick_up_point_coinvestment": 0,
                        "total": 0,
                    },
                    "seller_price_per_instance": float(item.get("price", 0)),
                    "order": {
                        "posting_number": payload.get("posting_number"),
                        "created_date": str(payload.get("in_process_at", ""))[:10],
                    },
                }
            )
    return result


def _finance_realization(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    try:
        month = int(body.get("month"))
        year = int(body.get("year"))
    except (TypeError, ValueError):
        return error_response(400, "month and year are required")
    return json_response(
        {
            "result": {
                "header": _realization_header(conn, month, year),
                "rows": _realization_rows(conn, month, year),
            }
        }
    )


def _finance_realization_posting(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    try:
        month = int(body.get("month"))
        year = int(body.get("year"))
    except (TypeError, ValueError):
        return error_response(400, "month and year are required")
    return json_response(
        {
            "header": _realization_header(conn, month, year),
            "rows": _realization_rows(conn, month, year),
        }
    )


def _campaign_rows(conn: sqlite3.Connection, query: dict[str, list[str]], body: dict[str, Any] | None = None) -> list[sqlite3.Row]:
    rows = conn.execute("SELECT * FROM campaigns ORDER BY campaign_id").fetchall()
    ids = query_values(query, "campaignIds")
    if not ids and body:
        ids = [str(value) for value in as_list(body.get("campaignIds"))]
    if ids:
        id_set = set(ids)
        rows = [row for row in rows if row["campaign_id"] in id_set]
    object_type = first_value(query, "advObjectType")
    if object_type:
        rows = [row for row in rows if row["adv_object_type"] == object_type]
    state = first_value(query, "state")
    if state:
        rows = [row for row in rows if row["state"] == state]
    return rows


def _campaign_list(conn: sqlite3.Connection, query: dict[str, list[str]]) -> tuple[int, str, bytes, dict[str, str]]:
    rows = _campaign_rows(conn, query)
    try:
        page = max(1, int(first_value(query, "page", "1") or "1"))
        page_size = max(1, min(100, int(first_value(query, "pageSize", "100") or "100")))
    except ValueError:
        page = 1
        page_size = 100
    start = (page - 1) * page_size
    chunk = rows[start : start + page_size]
    return json_response(
        {"list": [json_loads(row["payload_json"], {}) for row in chunk]}
    )


def _campaign_objects(conn: sqlite3.Connection, campaign_id: str) -> tuple[int, str, bytes, dict[str, str]]:
    campaign = conn.execute("SELECT * FROM campaigns WHERE campaign_id = ?", (campaign_id,)).fetchone()
    if campaign is None:
        return not_found("CAMPAIGN_NOT_FOUND")
    rows = conn.execute(
        "SELECT object_id FROM campaign_objects WHERE campaign_id = ? ORDER BY object_id",
        (campaign_id,),
    ).fetchall()
    return json_response({"list": [{"id": row["object_id"]} for row in rows]})


def _date_range_from_parts(date_from_value: Any, date_to_value: Any, default_days: int = 7) -> tuple[date, date] | None:
    date_from = parse_date(date_from_value)
    date_to = parse_date(date_to_value)
    if date_from is None and date_to is None:
        date_to = utcnow().date()
        date_from = date_to - timedelta(days=default_days - 1)
    elif date_to is None:
        date_to = utcnow().date()
    elif date_from is None:
        date_from = date_to - timedelta(days=default_days - 1)
    if date_from > date_to:
        return None
    return date_from, date_to


def _stats_rows(conn: sqlite3.Connection, campaign_ids: list[str], date_from: date, date_to: date) -> dict[str, list[sqlite3.Row]]:
    if not campaign_ids:
        return {}
    placeholders = ",".join("?" for _ in campaign_ids)
    rows = conn.execute(
        f"""
        SELECT * FROM campaign_stats
        WHERE campaign_id IN ({placeholders}) AND date BETWEEN ? AND ?
        ORDER BY campaign_id, date
        """,
        [*campaign_ids, date_from.isoformat(), date_to.isoformat()],
    ).fetchall()
    grouped: dict[str, list[sqlite3.Row]] = {}
    for row in rows:
        grouped.setdefault(row["campaign_id"], []).append(row)
    return grouped


def _group_stat_rows(rows: list[sqlite3.Row], group_by: str) -> list[dict[str, Any]]:
    buckets: dict[str, dict[str, Any]] = {}
    for row in rows:
        day_value = date.fromisoformat(row["date"])
        if group_by == "DATE":
            key = day_value.isoformat()
        elif group_by == "START_OF_WEEK":
            key = (day_value - timedelta(days=day_value.weekday())).isoformat()
        elif group_by == "START_OF_MONTH":
            key = day_value.replace(day=1).isoformat()
        else:
            key = "Итого"
        bucket = buckets.setdefault(
            key,
            {"date": key, "impressions": 0, "clicks": 0, "spend": 0.0, "orders": 0, "revenue": 0.0},
        )
        bucket["impressions"] += int(row["impressions"])
        bucket["clicks"] += int(row["clicks"])
        bucket["spend"] += float(row["spend"])
        bucket["orders"] += int(row["orders"])
        bucket["revenue"] += float(row["revenue"])
    if not buckets:
        if group_by == "NO_GROUP_BY":
            buckets["Итого"] = {"date": "Итого", "impressions": 0, "clicks": 0, "spend": 0.0, "orders": 0, "revenue": 0.0}
        else:
            return []
    return [buckets[key] for key in sorted(buckets)]


def _csv_text(rows: list[list[Any]]) -> str:
    buffer = io.StringIO()
    writer = csv.writer(buffer, delimiter=";", lineterminator="\r\n")
    for row in rows:
        writer.writerow(row)
    return "\ufeff" + buffer.getvalue()


def _campaign_report_csv(conn: sqlite3.Connection, campaign_id: str, date_from: date, date_to: date, group_by: str) -> str:
    stats = _stats_rows(conn, [campaign_id], date_from, date_to).get(campaign_id, [])
    grouped = _group_stat_rows(stats, group_by)
    output = [["", f"Кампания по продвижению товаров № {campaign_id}, период {date_from.isoformat()}-{date_to.isoformat()}"]]
    output.append(["Дата", "Показы", "Клики", "CTR (%)", "Расход, Р", "Заказы", "Выручка, Р", "ДРР (%)"])
    for row in grouped:
        impressions = int(row["impressions"])
        clicks = int(row["clicks"])
        spend = float(row["spend"])
        revenue = float(row["revenue"])
        ctr = round(clicks / impressions * 100, 2) if impressions else 0
        drr = round(spend / revenue * 100, 2) if revenue else 0
        output.append(
            [
                row["date"],
                impressions,
                clicks,
                number(ctr),
                number(spend),
                int(row["orders"]),
                number(revenue),
                number(drr),
            ]
        )
    return _csv_text(output)


def _performance_date_range(body: dict[str, Any]) -> tuple[date, date] | None:
    date_from_value = body.get("dateFrom")
    date_to_value = body.get("dateTo")
    if date_from_value or date_to_value:
        return _date_range_from_parts(date_from_value, date_to_value)
    from_value = parse_datetime(body.get("from"))
    to_value = parse_datetime(body.get("to"))
    if from_value or to_value:
        if from_value is None:
            from_value = to_value - timedelta(days=6) if to_value else None
        if to_value is None:
            to_value = utcnow()
        if from_value is None or from_value.date() > to_value.date():
            return None
        return from_value.date(), to_value.date()
    return _date_range_from_parts(None, None)


def _statistics_submit(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    campaigns = [str(value) for value in as_list(body.get("campaigns"))]
    if not campaigns:
        return error_response(400, "campaigns is required")
    period = _performance_date_range(body)
    if period is None:
        return error_response(400, "invalid date range")
    date_from, date_to = period
    if (date_to - date_from).days > 62:
        return error_response(400, "period must not exceed 62 days")
    group_by = str(body.get("groupBy") or "NO_GROUP_BY").upper()
    if group_by not in {"NO_GROUP_BY", "DATE", "START_OF_WEEK", "START_OF_MONTH"}:
        return error_response(400, "invalid groupBy")
    request = {
        "campaigns": campaigns,
        "from": f"{date_from.isoformat()}T00:00:00Z",
        "to": f"{date_to.isoformat()}T23:59:59Z",
        "dateFrom": date_from.isoformat(),
        "dateTo": date_to.isoformat(),
        "groupBy": group_by,
    }
    report_uuid = str(secrets.token_hex(16))
    now = iso_datetime(utcnow())
    link = f"/api/client/statistics/report?UUID={report_uuid}"
    conn.execute(
        """
        INSERT INTO report_jobs
            (uuid, kind, campaigns_json, date_from, date_to, group_by, state, link, error, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        """,
        (
            report_uuid,
            "STATS",
            json.dumps(campaigns, ensure_ascii=False),
            date_from.isoformat(),
            date_to.isoformat(),
            group_by,
            "OK",
            link,
            None,
            now,
            now,
        ),
    )
    conn.commit()
    return json_response({"UUID": report_uuid, "vendor": False, "request": request})


def _statistics_status(conn: sqlite3.Connection, uuid: str) -> tuple[int, str, bytes, dict[str, str]]:
    row = conn.execute("SELECT * FROM report_jobs WHERE uuid = ?", (uuid,)).fetchone()
    if row is None:
        return json_response({"error": "Report not found"}, 404)
    campaigns = json_loads(row["campaigns_json"], []) or []
    return json_response(
        {
            "UUID": row["uuid"],
            "state": row["state"],
            "createdAt": row["created_at"],
            "updatedAt": row["updated_at"],
            "request": {
                "campaigns": campaigns,
                "from": f"{row['date_from']}T00:00:00Z" if row["date_from"] else None,
                "to": f"{row['date_to']}T23:59:59Z" if row["date_to"] else None,
                "dateFrom": row["date_from"],
                "dateTo": row["date_to"],
                "groupBy": row["group_by"],
            },
            "error": row["error"],
            "link": row["link"],
            "kind": row["kind"],
        }
    )


def _statistics_report(conn: sqlite3.Connection, query: dict[str, list[str]]) -> tuple[int, str, bytes, dict[str, str]]:
    uuid = first_value(query, "UUID") or first_value(query, "uuid")
    if not uuid:
        return json_response({"error": "UUID is required"}, 400)
    row = conn.execute("SELECT * FROM report_jobs WHERE uuid = ?", (uuid,)).fetchone()
    if row is None:
        return json_response({"error": "Report not found"}, 404)
    campaigns = json_loads(row["campaigns_json"], []) or []
    date_from = date.fromisoformat(row["date_from"])
    date_to = date.fromisoformat(row["date_to"])
    group_by = row["group_by"]
    if len(campaigns) == 1:
        return text_response(_campaign_report_csv(conn, campaigns[0], date_from, date_to, group_by))
    buffer = io.BytesIO()
    with zipfile.ZipFile(buffer, "w", zipfile.ZIP_DEFLATED) as archive:
        for campaign_id in campaigns:
            archive.writestr(
                f"{campaign_id}.csv",
                _campaign_report_csv(conn, campaign_id, date_from, date_to, group_by),
            )
    return 200, "application/zip", buffer.getvalue(), {"Content-Disposition": "attachment; filename=reports.zip"}


def _query_date_range(query: dict[str, list[str]], default_days: int = 7) -> tuple[date, date] | None:
    date_from_value = first_value(query, "dateFrom")
    date_to_value = first_value(query, "dateTo")
    if date_from_value or date_to_value:
        return _date_range_from_parts(date_from_value, date_to_value, default_days=default_days)
    from_value = parse_datetime(first_value(query, "from"))
    to_value = parse_datetime(first_value(query, "to"))
    if from_value or to_value:
        if from_value is None:
            from_value = (to_value - timedelta(days=default_days - 1)) if to_value else None
        if to_value is None:
            to_value = utcnow()
        if from_value is None or from_value.date() > to_value.date():
            return None
        return from_value.date(), to_value.date()
    return _date_range_from_parts(None, None, default_days=default_days)


def _campaign_product_stats(conn: sqlite3.Connection, query: dict[str, list[str]]) -> tuple[int, str, bytes, dict[str, str]]:
    period = _query_date_range(query)
    if period is None:
        return json_response({"error": "invalid date range"}, 400)
    date_from, date_to = period
    campaigns = _campaign_rows(conn, query)
    campaign_ids = [row["campaign_id"] for row in campaigns if row["adv_object_type"] == "SKU"]
    stats = _stats_rows(conn, campaign_ids, date_from, date_to)
    output: list[list[Any]] = [["ID кампании", "Название", "Статус", "Расход, Р", "Показы", "Клики", "CTR (%)", "CPC, Р", "Заказы", "Выручка, Р", "ДРР (%)"]]
    for campaign in campaigns:
        if campaign["campaign_id"] not in campaign_ids:
            continue
        rows = stats.get(campaign["campaign_id"], [])
        impressions = sum(int(row["impressions"]) for row in rows)
        clicks = sum(int(row["clicks"]) for row in rows)
        spend = sum(float(row["spend"]) for row in rows)
        orders = sum(int(row["orders"]) for row in rows)
        revenue = sum(float(row["revenue"]) for row in rows)
        ctr = clicks / impressions * 100 if impressions else 0
        cpc = spend / clicks if clicks else 0
        drr = spend / revenue * 100 if revenue else 0
        output.append(
            [
                campaign["campaign_id"],
                campaign["title"],
                campaign["state"],
                number(spend),
                impressions,
                clicks,
                number(ctr),
                number(cpc),
                orders,
                number(revenue),
                number(drr),
            ]
        )
    return text_response(_csv_text(output))


def _daily_stats(conn: sqlite3.Connection, query: dict[str, list[str]]) -> tuple[int, str, bytes, dict[str, str]]:
    period = _query_date_range(query)
    if period is None:
        return json_response({"error": "invalid date range"}, 400)
    date_from, date_to = period
    campaigns = _campaign_rows(conn, query)
    campaign_ids = [row["campaign_id"] for row in campaigns]
    stats = _stats_rows(conn, campaign_ids, date_from, date_to)
    output: list[list[Any]] = [["ID кампании", "Название кампании", "Дата", "Показы", "Клики", "Расход, Р", "Заказы", "Выручка, Р"]]
    for campaign in campaigns:
        for row in stats.get(campaign["campaign_id"], []):
            output.append(
                [
                    campaign["campaign_id"],
                    campaign["title"],
                    row["date"],
                    row["impressions"],
                    row["clicks"],
                    number(row["spend"]),
                    row["orders"],
                    number(row["revenue"]),
                ]
            )
    return text_response(_csv_text(output))


def _performance_token(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    store = store_row(conn)
    if (
        str(body.get("client_id") or "") != store["performance_client_id"]
        or str(body.get("client_secret") or "") != store["performance_client_secret"]
    ):
        return json_response({"error": "invalid_client"}, 401)
    if str(body.get("grant_type") or "") != "client_credentials":
        return json_response({"error": "unsupported_grant_type"}, 400)
    token = secrets.token_urlsafe(32)
    now = utcnow()
    expires = now + timedelta(seconds=1800)
    conn.execute(
        "INSERT INTO performance_tokens (token, expires_at, created_at) VALUES (?, ?, ?)",
        (token, iso_datetime(expires), iso_datetime(now)),
    )
    conn.commit()
    return json_response({"access_token": token, "expires_in": 1800, "token_type": "Bearer"})


def _seller_roles(conn: sqlite3.Connection) -> tuple[int, str, bytes, dict[str, str]]:
    return json_response(
        {
            "expires_at": iso_datetime(utcnow() + timedelta(days=180)),
            "roles": [{"name": "Mock Ozon Seller API", "methods": SELLER_METHODS}],
        }
    )


def _seller_info(conn: sqlite3.Connection) -> tuple[int, str, bytes, dict[str, str]]:
    store = store_row(conn)
    now = utcnow()
    return json_response(
        {
            "company": {
                "country": "RU",
                "currency": store["currency"],
                "inn": store["inn"],
                "legal_name": store["company_name"],
                "name": store["name"],
                "ogrn": store["ogrn"],
                "ownership_form": "ООО",
                "tax_system": store["tax_system"],
            },
            "ratings": [
                {
                    "name": "Рейтинг продавца",
                    "rating": "seller_rating",
                    "value": 4.8,
                    "formatted": "4.8",
                    "value_type": "REVIEW_SCORE",
                    "status": "OK",
                    "current_value": {
                        "value": 4.8,
                        "formatted": "4.8",
                        "date_from": iso_datetime(now - timedelta(days=30)),
                        "date_to": iso_datetime(now),
                        "status": {"danger": False, "warning": False, "premium": True},
                    },
                    "past_value": {
                        "value": 4.7,
                        "formatted": "4.7",
                        "date_from": iso_datetime(now - timedelta(days=60)),
                        "date_to": iso_datetime(now - timedelta(days=30)),
                        "status": {"danger": False, "warning": False, "premium": True},
                    },
                }
            ],
            "subscription": {
                "is_premium": bool(store["subscription_premium"]),
                "type": store["subscription_type"],
            },
        }
    )


def _product_list(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    filters = body.get("filter") or {}
    rows = _product_rows(conn, filters)
    limit = parse_limit(body.get("limit"), default=1000, maximum=1000)
    chunk, next_cursor = page_items(rows, body.get("last_id"), limit)
    return json_response(
        {
            "result": {
                "items": [_product_list_item(conn, row) for row in chunk],
                "last_id": next_cursor,
                "total": len(rows),
                "total_items": len(rows),
            }
        }
    )


def _product_info_list(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    product_ids = [str(value) for value in as_list(body.get("product_id"))]
    offer_ids = [str(value) for value in as_list(body.get("offer_id"))]
    skus = [str(value) for value in as_list(body.get("sku"))]
    rows = _products_for_ids(conn, product_ids, offer_ids, skus) if product_ids or offer_ids or skus else conn.execute("SELECT * FROM products ORDER BY product_id").fetchall()
    return json_response({"items": [_product_info_item(conn, row) for row in rows]})


def _product_attributes_list(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    filters = body.get("filter") or {}
    rows = _product_rows(conn, filters)
    sort_dir = str(body.get("sort_dir") or "ASC").upper()
    rows.sort(key=lambda row: row["sku"], reverse=sort_dir == "DESC")
    limit = parse_limit(body.get("limit"), default=1000, maximum=1000)
    chunk, next_cursor = page_items(rows, body.get("last_id"), limit)
    return json_response(
        {
            "result": [_product_attributes_item(row) for row in chunk],
            "last_id": next_cursor,
            "total": str(len(rows)),
        }
    )


def _product_description(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    offer_id = body.get("offer_id")
    product_id = body.get("product_id")
    row = _product_by_offer(conn, offer_id) if offer_id else (_product_by_id(conn, product_id) if product_id else None)
    if row is None:
        return not_found("PRODUCT_NOT_FOUND")
    return json_response({"result": _product_description_item(row)})


def _product_rating(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    skus = [str(value) for value in as_list(body.get("skus"))]
    rows = [_product_by_sku(conn, value) for value in skus] if skus else conn.execute("SELECT * FROM products ORDER BY product_id").fetchall()
    rows = [row for row in rows if row is not None]
    return json_response({"products": [_product_rating_item(row) for row in rows]})


def _product_pictures(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    product_ids = [str(value) for value in as_list(body.get("product_id"))]
    rows = _products_for_ids(conn, product_ids, [], [])
    return json_response({"items": [_product_pictures_item(row) for row in rows]})


def _category_tree(conn: sqlite3.Connection) -> tuple[int, str, bytes, dict[str, str]]:
    categories = conn.execute("SELECT * FROM categories ORDER BY category_id").fetchall()
    return json_response(
        {
            "result": [
                {
                    "description_category_id": row["category_id"],
                    "category_name": row["name"],
                    "type_id": row["type_id"],
                    "type_name": row["type_name"],
                    "disabled": False,
                    "children": [],
                }
                for row in categories
            ]
        }
    )


def _category_attributes(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    category_id = body.get("description_category_id")
    type_id = body.get("type_id")
    rows = conn.execute(
        """
        SELECT * FROM attributes
        WHERE (? IS NULL OR category_id = ?) AND (? IS NULL OR type_id = ?)
        ORDER BY attribute_id
        """,
        (category_id, category_id, type_id, type_id),
    ).fetchall()
    return json_response(
        {
            "result": [
                {
                    "id": row["attribute_id"],
                    "name": row["name"],
                    "description": "",
                    "type": "string",
                    "is_required": bool(row["is_required"]),
                    "dictionary_id": row["dictionary_id"],
                    "group_id": 0,
                    "group_name": "Основные",
                    "is_aspect": False,
                    "is_collection": False,
                    "max_value_count": 1,
                }
                for row in rows
            ]
        }
    )


def _product_prices(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    rows = _product_rows(conn, body.get("filter") or {})
    limit = parse_limit(body.get("limit"), default=1000, maximum=1000)
    chunk, next_cursor = page_items(rows, body.get("cursor"), limit)
    return json_response(
        {
            "cursor": next_cursor,
            "items": [_product_price_item(row) for row in chunk],
            "total": len(rows),
            "total_items": len(rows),
        }
    )


def _product_stocks(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    rows = _product_rows(conn, body.get("filter") or {})
    limit = parse_limit(body.get("limit"), default=1000, maximum=1000)
    chunk, next_cursor = page_items(rows, body.get("cursor"), limit)
    return json_response(
        {
            "cursor": next_cursor,
            "items": [_product_stock_item(conn, row) for row in chunk],
            "total": len(rows),
            "total_items": len(rows),
        }
    )


def _product_stocks_by_warehouse(conn: sqlite3.Connection, scheme: str, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    offer_ids = [str(value) for value in as_list(body.get("offer_id") or body.get("offer_ids"))]
    skus = [str(value) for value in as_list(body.get("sku") or body.get("skus"))]
    rows = _stock_warehouse_rows(conn, scheme, offer_ids, skus)
    limit = parse_limit(body.get("limit"), default=1000, maximum=1000)
    chunk, next_cursor = page_items(rows, body.get("cursor"), limit)
    products = []
    for row in chunk:
        item = {
            "present": int(row["present"]),
            "reserved": int(row["reserved"]),
            "warehouse_id": int(row["warehouse_id"]),
            "warehouse_name": row["warehouse_name"],
            "sku": int(row["product_sku"]),
            "product_id": int(row["product_id"]),
            "offer_id": row["offer_id"],
        }
        if scheme == "fbs":
            item["free_stock"] = int(row["available"])
        products.append(item)
    return json_response({"cursor": next_cursor, "has_next": bool(next_cursor), "products": products})


def _analytics_stocks(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    skus = [str(value) for value in as_list(body.get("skus"))]
    warehouse_ids = [str(value) for value in as_list(body.get("warehouse_ids"))]
    rows = _analytics_stock_rows(conn, skus, warehouse_ids)
    items = []
    for row in rows:
        idc = float(row["idc"])
        items.append(
            {
                "ads": float(row["ads"]),
                "ads_cluster": float(row["ads"]),
                "available_stock_count": int(row["available"]),
                "cluster_id": int(row["cluster_id"]),
                "cluster_name": row["cluster_name"],
                "days_without_sales": 0,
                "days_without_sales_cluster": 0,
                "excess_stock_count": 0,
                "expiring_stock_count": 0,
                "idc": idc,
                "idc_cluster": idc,
                "inbound_replenishment": 0,
                "item_tags": [],
                "macrolocal_cluster_id": 0,
                "name": row["product_name"],
                "offer_id": row["offer_id"],
                "other_stock_count": 0,
                "outbound_pending_delivery": 0,
                "outbound_returns_picking": 0,
                "outbound_returns_ready_to_ship": 0,
                "outbound_returns_return_to_seller": 0,
                "requested_stock_count": 0,
                "return_from_customer_stock_count": 0,
                "return_to_seller_stock_count": 0,
                "sku": int(row["product_sku"]),
                "stock_defect_stock_count": 0,
                "stock_not_being_sold": 0,
                "transit_defect_stock_count": 0,
                "transit_stock_count": int(row["in_transit"]),
                "turnover_grade": _turnover_grade(idc),
                "turnover_grade_cluster": _turnover_grade(idc),
                "valid_stock_count": int(row["present"]),
                "waiting_docs_stock_count": 0,
                "waiting_docs_to_export_stock_count": 0,
                "warehouse_id": int(row["warehouse_id"]),
                "warehouse_name": row["warehouse_name"],
            }
        )
    return json_response({"items": items})


def _analytics_turnover(conn: sqlite3.Connection, body: dict[str, Any]) -> tuple[int, str, bytes, dict[str, str]]:
    rows = conn.execute(
        """
        SELECT p.product_id, p.sku, p.offer_id, p.name,
               SUM(s.present) AS current_stock, SUM(s.available) AS available,
               SUM(s.in_transit) AS in_transit, AVG(s.ads) AS ads, AVG(s.idc) AS idc,
               AVG(s.turnover) AS turnover
        FROM products p
        JOIN stocks s ON s.product_id = p.product_id
        GROUP BY p.product_id
        ORDER BY p.product_id
        """
    ).fetchall()
    items = []
    for row in rows:
        idc = max(0.0, float(row["idc"] or 0))
        items.append(
            {
                "ads": float(row["ads"] or 0),
                "current_stock": int(row["current_stock"] or 0),
                "idc": idc,
                "idc_grade": _turnover_grade(idc),
                "name": row["name"],
                "offer_id": row["offer_id"],
                "sku": int(row["sku"]),
                "turnover": float(row["turnover"] or 0),
                "turnover_grade": _turnover_grade(idc),
            }
        )
    return json_response({"items": items})


def _warehouse_list(conn: sqlite3.Connection, scheme: str) -> tuple[int, str, bytes, dict[str, str]]:
    rows = conn.execute(
        "SELECT * FROM warehouses WHERE scheme = ? ORDER BY warehouse_id",
        ("fbs" if scheme == "fbs" else "fbo",),
    ).fetchall()
    if scheme == "fbs":
        return json_response(
            {
                "cursor": "",
                "has_next": False,
                "warehouses": [
                    {
                        "warehouse_id": row["warehouse_id"],
                        "name": row["name"],
                        "address_info": {"address": row["address"], "utc": "UTC+3"},
                        "is_rfbs": False,
                        "is_kgt": False,
                        "is_express": False,
                        "is_comfort": False,
                        "is_auto_assembly": False,
                        "is_waybill_enabled": False,
                        "status": "ACTIVE" if row["is_active"] else "ARCHIVED",
                        "warehouse_type": row["warehouse_type"],
                        "updated_at": iso_datetime(utcnow()),
                        "created_at": iso_datetime(utcnow()),
                    }
                    for row in rows
                ],
            }
        )
    return json_response(
        {
            "warehouses": [
                {
                    "warehouse_id": row["warehouse_id"],
                    "name": row["name"],
                    "short_name": row["short_name"],
                    "address": row["address"],
                    "timezone": row["timezone"],
                    "is_active": bool(row["is_active"]),
                    "warehouse_type": row["warehouse_type"],
                    "country_iso_numeric": 643,
                    "is_cross_dock": False,
                    "is_distribution_center": False,
                    "is_edo": False,
                    "is_express": False,
                    "is_for_supply": bool(row["is_for_supply"]),
                }
                for row in rows
            ]
        }
    )


def _reviews_guard(conn: sqlite3.Connection) -> tuple[int, str, bytes, dict[str, str]] | None:
    store = store_row(conn)
    if not _review_available(store):
        return error_response(403, "REVIEWS_SUBSCRIPTION_REQUIRED")
    return None


def _dispatch_seller(
    conn: sqlite3.Connection,
    method: str,
    path: str,
    query: dict[str, list[str]],
    body: dict[str, Any],
    headers: Any,
) -> tuple[int, str, bytes, dict[str, str]]:
    if method != "POST":
        return not_found("NOT_FOUND")
    if not seller_authenticated(conn, headers):
        return error_response(401, "UNAUTHENTICATED")
    if path == "/v1/roles":
        return _seller_roles(conn)
    if path == "/v1/seller/info":
        return _seller_info(conn)
    if path == "/v3/product/list":
        return _product_list(conn, body)
    if path == "/v3/product/info/list":
        return _product_info_list(conn, body)
    if path == "/v4/product/info/attributes":
        return _product_attributes_list(conn, body)
    if path == "/v1/product/info/description":
        return _product_description(conn, body)
    if path == "/v1/product/rating-by-sku":
        return _product_rating(conn, body)
    if path == "/v2/product/pictures/info":
        return _product_pictures(conn, body)
    if path == "/v1/description-category/tree":
        return _category_tree(conn)
    if path == "/v1/description-category/attribute":
        return _category_attributes(conn, body)
    if path == "/v5/product/info/prices":
        return _product_prices(conn, body)
    if path == "/v4/product/info/stocks":
        return _product_stocks(conn, body)
    if path == "/v2/product/info/stocks-by-warehouse/fbs":
        return _product_stocks_by_warehouse(conn, "fbs", body)
    if path == "/v1/product/info/stocks-by-warehouse/fbo":
        return _product_stocks_by_warehouse(conn, "fbo", body)
    if path == "/v1/analytics/stocks":
        return _analytics_stocks(conn, body)
    if path == "/v1/analytics/turnover/stocks":
        return _analytics_turnover(conn, body)
    if path == "/v2/warehouse/list":
        return _warehouse_list(conn, "fbs")
    if path == "/v1/warehouse/ozon/list":
        return _warehouse_list(conn, "fbo")
    if path == "/v4/posting/fbs/list":
        return _posting_list(conn, "fbs", body)
    if path == "/v3/posting/fbs/get":
        return _posting_get(conn, "fbs", body)
    if path == "/v3/posting/fbo/list":
        return _posting_list(conn, "fbo", body)
    if path == "/v2/posting/fbo/get":
        return _posting_get(conn, "fbo", body)
    if path == "/v1/returns/list":
        return _returns_list(conn, body)
    if path == "/v1/finance/accrual/types":
        return _finance_types(conn)
    if path == "/v1/finance/accrual/by-day":
        return _finance_by_day(conn, body)
    if path == "/v1/finance/accrual/postings":
        return _finance_postings(conn, body)
    if path == "/v1/finance/balance":
        return _finance_balance(conn, body)
    if path == "/v1/finance/cash-flow-statement/list":
        return _finance_cash_flow(conn, body)
    if path == "/v2/finance/realization":
        return _finance_realization(conn, body)
    if path == "/v1/finance/realization/posting":
        return _finance_realization_posting(conn, body)
    if path == "/v2/review/list":
        guard = _reviews_guard(conn)
        return guard if guard else _review_list(conn, body)
    if path == "/v1/review/comment/list":
        guard = _reviews_guard(conn)
        return guard if guard else _review_comments_list(conn, body)
    if path == "/v1/review/comment/create":
        guard = _reviews_guard(conn)
        return guard if guard else _review_comment_create(conn, body)
    if path == "/v2/review/info":
        guard = _reviews_guard(conn)
        return guard if guard else _review_info(conn, body)
    if path == "/v2/review/count":
        guard = _reviews_guard(conn)
        return guard if guard else _review_count(conn)
    return not_found("NOT_FOUND")


def _dispatch_performance(
    conn: sqlite3.Connection,
    method: str,
    path: str,
    query: dict[str, list[str]],
    body: dict[str, Any],
    headers: Any,
) -> tuple[int, str, bytes, dict[str, str]]:
    if path == "/api/client/token":
        if method != "POST":
            return not_found("NOT_FOUND")
        return _performance_token(conn, body)
    if not performance_authenticated(conn, headers):
        return json_response({"error": "invalid_token"}, 401)
    if path == "/api/client/campaign" and method == "GET":
        return _campaign_list(conn, query)
    if path == "/api/client/statistics" and method == "POST":
        return _statistics_submit(conn, body)
    if path == "/api/client/statistics/report" and method == "GET":
        return _statistics_report(conn, query)
    if path == "/api/client/statistics/campaign/product" and method == "GET":
        return _campaign_product_stats(conn, query)
    if path == "/api/client/statistics/daily" and method == "GET":
        return _daily_stats(conn, query)
    match = re.match(r"^/api/client/statistics/([^/]+)$", path)
    if match and method == "GET":
        return _statistics_status(conn, match.group(1))
    match = re.match(r"^/api/client/campaign/([^/]+)/objects$", path)
    if match and method == "GET":
        return _campaign_objects(conn, match.group(1))
    return not_found("NOT_FOUND")


def _health(db_path: Path) -> tuple[int, str, bytes, dict[str, str]]:
    stores = []
    totals = {"products": 0, "postings": 0, "returns": 0, "reviews": 0, "campaigns": 0}

    for candidate in _candidate_db_paths(db_path):
        conn = db.connect(candidate)
        try:
            store = db.get_store(conn)
            if store is None:
                continue

            db.extend_activity(conn)

            counts = {
                "products": conn.execute("SELECT COUNT(*) FROM products").fetchone()[0],
                "postings": conn.execute("SELECT COUNT(*) FROM postings").fetchone()[0],
                "returns": conn.execute("SELECT COUNT(*) FROM returns").fetchone()[0],
                "reviews": conn.execute("SELECT COUNT(*) FROM reviews").fetchone()[0],
                "campaigns": conn.execute("SELECT COUNT(*) FROM campaigns").fetchone()[0],
            }
            for key, value in counts.items():
                totals[key] += value
            stores.append({
                "name": store["name"],
                "client_id": store["client_id"],
                "database": candidate.name,
                **counts,
            })
        finally:
            conn.close()

    return json_response(
        {
            "status": "ok",
            "service": "mock-ozon",
            "store": stores[0]["name"] if len(stores) == 1 else ("multiple" if stores else None),
            "stores": stores,
            **totals,
        }
    )


def _mock_error(value: str) -> tuple[int, str, bytes, dict[str, str]]:
    status = 500
    message = "MOCK_ERROR"
    if ":" in value:
        head, tail = value.split(":", 1)
        try:
            status = int(head)
            message = tail or message
        except ValueError:
            pass
    elif value.isdigit():
        status = int(value)
    headers = {"Retry-After": "1"} if status == 429 else {}
    return error_response(status, message, headers)


def dispatch(
    method: str,
    parsed_path: str,
    query: dict[str, list[str]],
    body: dict[str, Any],
    headers: Any,
    db_path: Path,
) -> tuple[int, str, bytes, dict[str, str]]:
    mock_error = headers.get("X-Mock-Error")
    if mock_error:
        return _mock_error(str(mock_error))
    if parsed_path == "/":
        return json_response(
            {
                "service": "mock-ozon",
                "health": "/__mock/health",
                "extend": "/__mock/extend",
                "description": "Local Ozon Seller API + Performance API mock",
                "seller_auth": "Client-Id + Api-Key",
                "performance_auth": "POST /api/client/token",
            }
        )
    if parsed_path == "/__mock/health":
        return _health(db_path)
    if parsed_path == "/__mock/reset":
        if method != "POST":
            return not_found("NOT_FOUND")
        db.reset_database(db_path)
        return json_response({"status": "reset"})
    if parsed_path == "/__mock/extend":
        if method != "POST":
            return not_found("NOT_FOUND")
        results = db.extend_all_databases(db_path)
        return json_response({"status": "extended", "stores": results})
    if parsed_path.startswith("/api/client/"):
        target_db = (
            _select_performance_db_by_client(db_path, body)
            if parsed_path == "/api/client/token"
            else _select_performance_db_by_token(db_path, headers)
        )
        conn = db.connect(target_db)
        try:
            db.extend_activity(conn)
            return _dispatch_performance(conn, method, parsed_path, query, body, headers)
        finally:
            conn.close()
    conn = db.connect(_select_seller_db_path(db_path, headers))
    try:
        db.extend_activity(conn)
        return _dispatch_seller(conn, method, parsed_path, query, body, headers)
    finally:
        conn.close()


class MockHTTPServer(ThreadingHTTPServer):
    daemon_threads = True

    def __init__(self, server_address: tuple[str, int], request_handler: type[BaseHTTPRequestHandler], db_path: Path):
        super().__init__(server_address, request_handler)
        self.db_path = Path(db_path)


class MockHandler(BaseHTTPRequestHandler):
    server_version = "MockOzon/1.0"
    protocol_version = "HTTP/1.1"

    def log_message(self, fmt: str, *args: Any) -> None:
        if os.environ.get("MOCK_OZON_QUIET"):
            return
        super().log_message(fmt, *args)

    def _read_body(self) -> dict[str, Any]:
        length = int(self.headers.get("Content-Length") or 0)
        if length <= 0:
            return {}
        raw = self.rfile.read(length)
        if not raw:
            return {}
        try:
            parsed = json.loads(raw)
        except json.JSONDecodeError:
            return {"__invalid_json__": True}
        return parsed if isinstance(parsed, dict) else {"__invalid_json__": True}

    def _handle(self, method: str) -> None:
        parsed = urlparse(self.path)
        query = parse_qs(parsed.query, keep_blank_values=True)
        body = self._read_body() if method in {"POST", "PUT", "PATCH"} else {}
        if isinstance(body, dict) and body.get("__invalid_json__"):
            status, content_type, payload, extra_headers = error_response(400, "INVALID_JSON")
        else:
            try:
                status, content_type, payload, extra_headers = dispatch(
                    method,
                    parsed.path,
                    query,
                    body,
                    self.headers,
                    self.server.db_path,
                )
            except Exception as exc:  # noqa: BLE001 - the mock should return a useful error
                status, content_type, payload, extra_headers = error_response(500, f"Mock server error: {type(exc).__name__}: {exc}")
        self.send_response(status)
        self.send_header("Content-Type", content_type)
        self.send_header("Content-Length", str(len(payload)))
        for key, value in extra_headers.items():
            self.send_header(key, value)
        self.end_headers()
        if method != "HEAD":
            self.wfile.write(payload)

    def do_GET(self) -> None:  # noqa: N802
        self._handle("GET")

    def do_POST(self) -> None:  # noqa: N802
        self._handle("POST")

    def do_OPTIONS(self) -> None:  # noqa: N802
        self.send_response(204)
        self.send_header("Allow", "GET, POST, OPTIONS")
        self.send_header("Content-Length", "0")
        self.end_headers()


def main() -> None:
    db_path = Path(os.environ.get("MOCK_OZON_DB", str(db.DEFAULT_DB_PATH)))
    host = os.environ.get("MOCK_OZON_HOST", "0.0.0.0")
    port = int(os.environ.get("MOCK_OZON_PORT", "8090"))
    db.ensure_database(db_path)
    server = MockHTTPServer((host, port), MockHandler, db_path)
    print(f"Mock Ozon API listening on http://{host}:{port}", flush=True)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        server.server_close()


if __name__ == "__main__":
    main()
