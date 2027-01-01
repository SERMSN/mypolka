from __future__ import annotations

import json
import os
import re
import uuid
from datetime import date, datetime, timedelta, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any
from urllib.parse import parse_qs, urlparse

import db
import seed_data

DB_PATH = Path(os.environ.get("MOCK_WB_DB", str(db.DEFAULT_DB_PATH)))

HOSTS: dict[str, dict[str, Any]] = {
    "common-api.wb-mock.test": {"api": "general", "category": None},
    "content-api.wb-mock.test": {"api": "content", "category": "content"},
    "discounts-prices-api.wb-mock.test": {"api": "prices", "category": "prices"},
    "marketplace-api.wb-mock.test": {"api": "marketplace", "category": "marketplace"},
    "seller-analytics-api.wb-mock.test": {"api": "analytics", "category": "analytics"},
    "finance-api.wb-mock.test": {"api": "finance", "category": "finance"},
    "advert-api.wb-mock.test": {"api": "promotion", "category": "promotion"},
    "feedbacks-api.wb-mock.test": {"api": "questions", "category": "questions"},
    "returns-api.wb-mock.test": {"api": "returns", "category": "returns"},
    "statistics-api.wb-mock.test": {"api": "statistics", "category": "statistics"},
}

STATUS_TEXT = {
    400: "Bad Request",
    401: "Unauthorized",
    403: "Forbidden",
    404: "Not Found",
    405: "Method Not Allowed",
    429: "Too Many Requests",
    500: "Internal Server Error",
}


def utcnow() -> datetime:
    return datetime.now(timezone.utc).replace(microsecond=0)


def iso(value: datetime) -> str:
    return value.astimezone(timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z")


def no_content() -> tuple[int, str, bytes, dict[str, str]]:
    return 204, "application/json; charset=utf-8", b"", {"Cache-Control": "no-store"}


def json_response(payload: Any, status: int = 200, headers: dict[str, str] | None = None) -> tuple[int, str, bytes, dict[str, str]]:
    body = json.dumps(payload, ensure_ascii=False, separators=(",", ":")).encode("utf-8")
    response_headers = {"Cache-Control": "no-store"}
    response_headers.update(headers or {})
    return status, "application/json; charset=utf-8", body, response_headers


def problem_response(
    status: int,
    detail: str,
    *,
    title: str | None = None,
    code: str | None = None,
    headers: dict[str, str] | None = None,
) -> tuple[int, str, bytes, dict[str, str]]:
    payload = {
        "title": title or STATUS_TEXT.get(status, "Error"),
        "detail": detail,
        "status": status,
        "statusText": STATUS_TEXT.get(status, "Error"),
        "requestId": str(uuid.uuid4()),
        "origin": "mock-wb",
        "timestamp": iso(utcnow()),
    }
    if code:
        payload["code"] = code
    body = json.dumps(payload, ensure_ascii=False, separators=(",", ":")).encode("utf-8")
    response_headers = {
        "Cache-Control": "no-store",
        "Content-Type": "application/problem+json; charset=utf-8",
    }
    response_headers.update(headers or {})
    return status, "application/problem+json; charset=utf-8", body, response_headers


def not_found(detail: str = "path not found") -> tuple[int, str, bytes, dict[str, str]]:
    return problem_response(404, detail, title="Not Found", code="NOT_FOUND")


def method_not_allowed(allowed: str) -> tuple[int, str, bytes, dict[str, str]]:
    return problem_response(
        405,
        "method is not allowed",
        title="Method Not Allowed",
        code="METHOD_NOT_ALLOWED",
        headers={"Allow": allowed},
    )


def unauthorized(detail: str = "token is missing, malformed or expired") -> tuple[int, str, bytes, dict[str, str]]:
    return problem_response(401, detail, title="Unauthorized", code="UNAUTHORIZED")


def forbidden(detail: str = "scope is not allowed for this resource") -> tuple[int, str, bytes, dict[str, str]]:
    return problem_response(403, detail, title="Forbidden", code="FORBIDDEN")


def request_host(headers: Any) -> str:
    raw = str(headers.get("Host") or "").strip().lower()
    if raw.startswith("["):
        return raw
    return raw.split(":", 1)[0].rstrip(".")


def authenticate(
    conn: Any,
    headers: Any,
    *,
    category: str | None = None,
    write: bool = False,
) -> tuple[dict[str, Any] | None, tuple[int, str, bytes, dict[str, str]] | None]:
    raw = str(headers.get("Authorization") or "").strip()
    if not raw:
        return None, unauthorized("token is missing")
    payload = db.jwt_decode(raw)
    if payload is None:
        return None, unauthorized("token is invalid or expired")
    token = conn.execute(
        "SELECT * FROM tokens WHERE jti = ? AND active = 1",
        (str(payload.get("id") or ""),),
    ).fetchone()
    if token is None:
        return None, unauthorized("token is revoked or unknown")
    store = conn.execute("SELECT * FROM stores WHERE id = ?", (token["store_id"],)).fetchone()
    if store is None or str(store["sid"]) != str(payload.get("sid") or ""):
        return None, unauthorized("token store does not match")
    if write and bool(token["read_only"]):
        return None, forbidden("token is read-only")
    if category is not None:
        bit = db.CATEGORY_BITS.get(category)
        if bit is None or not (int(token["categories_mask"]) & (1 << bit)):
            return None, forbidden()
    return {"store": store, "token": token, "payload": payload}, None


def health_payload(db_path: Path) -> dict[str, Any]:
    payload = db.health(db_path)
    payload["hosts"] = [
        {"host": host, "api": meta["api"], "category": meta["category"]}
        for host, meta in HOSTS.items()
    ]
    payload["service"] = "mock-wb"
    payload["status"] = "ok"
    return payload


def bad_request(detail: str) -> tuple[int, str, bytes, dict[str, str]]:
    return problem_response(400, detail, title="Bad Request", code="BAD_REQUEST")


def _as_int(value: Any, default: int = 0) -> int:
    try:
        return int(value)
    except (TypeError, ValueError):
        return default


def _first_value(items: dict[str, Any], key: str, default: Any = None) -> Any:
    values = items.get(key)
    if isinstance(values, list):
        return values[0] if values else default
    return values if values is not None else default


def _body_list(body: dict[str, Any], key: str) -> list[int]:
    value = body.get(key)
    if not isinstance(value, list):
        return []
    result: list[int] = []
    for item in value:
        try:
            result.append(int(item))
        except (TypeError, ValueError):
            continue
    return result


def _json_value(value: Any, default: Any) -> Any:
    if value in (None, ""):
        return default
    if isinstance(value, (dict, list)):
        return value
    try:
        return json.loads(str(value))
    except (TypeError, ValueError):
        return default


def _card_payload(row: Any) -> dict[str, Any]:
    raw = _json_value(row["raw"], None)
    if isinstance(raw, dict):
        return raw
    return {
        "nmID": int(row["nm_id"]),
        "imtID": row["imt_id"],
        "nmUUID": row["nm_uuid"],
        "subjectID": row["subject_id"],
        "subjectName": row["subject_name"],
        "vendorCode": row["vendor_code"],
        "brand": row["brand"],
        "title": row["title"],
        "description": row["description"],
        "needKiz": bool(row["need_kiz"]),
        "kizMarked": bool(row["kiz_marked"]),
        "photos": _json_value(row["photos"], []),
        "video": row["video"] or "",
        "wholesale": _json_value(row["wholesale"], {}),
        "dimensions": _json_value(row["dimensions"], {}),
        "documents": _json_value(row["documents"], {}),
        "characteristics": _json_value(row["characteristics"], []),
        "sizes": _json_value(row["sizes"], []),
        "tags": _json_value(row["tags"], []),
        "createdAt": row["created_at"],
        "updatedAt": row["updated_at"],
    }


def _cards_payload(conn: Any, store_id: int, body: dict[str, Any]) -> dict[str, Any]:
    settings = body.get("settings") if isinstance(body.get("settings"), dict) else {}
    cursor_in = settings.get("cursor") if isinstance(settings.get("cursor"), dict) else {}
    filter_in = settings.get("filter") if isinstance(settings.get("filter"), dict) else {}
    sort_in = settings.get("sort") if isinstance(settings.get("sort"), dict) else {}
    ascending = bool(sort_in.get("ascending", False))
    limit = max(1, min(100, _as_int(cursor_in.get("limit"), 10)))

    direction = "ASC" if ascending else "DESC"
    rows = conn.execute(
        f'SELECT * FROM cards WHERE store_id = ? ORDER BY updated_at {direction}, nm_id {direction}',
        (store_id,),
    ).fetchall()

    with_photo = _as_int(filter_in.get("withPhoto"), 0)
    text_search = str(filter_in.get("textSearch") or "").strip().lower()
    object_ids = {_as_int(value) for value in (filter_in.get("objectIDs") or [])}
    brands = {str(value) for value in (filter_in.get("brands") or [])}
    tag_ids = {_as_int(value) for value in (filter_in.get("tagIDs") or [])}
    imt_id = filter_in.get("imtID")
    imt_filter = _as_int(imt_id) if imt_id not in (None, "") else None

    filtered = []
    for row in rows:
        photos = _json_value(row["photos"], [])
        if with_photo == 1 and not photos:
            continue
        if with_photo == 2 and photos:
            continue
        if object_ids and _as_int(row["subject_id"]) not in object_ids:
            continue
        if brands and str(row["brand"] or "") not in brands:
            continue
        if imt_filter is not None and _as_int(row["imt_id"]) != imt_filter:
            continue
        tags = _json_value(row["tags"], [])
        if tag_ids and not tag_ids.intersection({_as_int(tag.get("id")) for tag in tags if isinstance(tag, dict)}):
            continue
        if text_search:
            sizes = _json_value(row["sizes"], [])
            skus = []
            for size in sizes:
                if isinstance(size, dict):
                    skus.extend(str(sku) for sku in size.get("skus", []))
            haystack = " ".join(
                [
                    str(row["nm_id"]),
                    str(row["vendor_code"] or ""),
                    str(row["title"] or ""),
                    str(row["subject_name"] or ""),
                    " ".join(skus),
                ]
            ).lower()
            if text_search not in haystack:
                continue
        filtered.append(row)

    cursor_updated = str(cursor_in.get("updatedAt") or "")
    cursor_nm = _as_int(cursor_in.get("nmID"), 0)
    if cursor_updated:
        if ascending:
            filtered = [
                row
                for row in filtered
                if (str(row["updated_at"]), int(row["nm_id"])) > (cursor_updated, cursor_nm)
            ]
        else:
            filtered = [
                row
                for row in filtered
                if (str(row["updated_at"]), int(row["nm_id"])) < (cursor_updated, cursor_nm)
            ]

    page = filtered[:limit]
    cards = [_card_payload(row) for row in page]
    cursor = {
        "updatedAt": str(page[-1]["updated_at"]) if page else "",
        "nmID": int(page[-1]["nm_id"]) if page else 0,
        "total": len(page),
    }
    return {"cards": cards, "cursor": cursor}


def _content_parents(conn: Any, store_id: int) -> dict[str, Any]:
    rows = conn.execute(
        """
        SELECT DISTINCT parent_id, parent_name
        FROM categories
        WHERE store_id = ? AND parent_id IS NOT NULL
        ORDER BY parent_id
        """,
        (store_id,),
    ).fetchall()
    return {
        "data": [
            {"name": row["parent_name"], "id": int(row["parent_id"]), "isVisible": True}
            for row in rows
        ],
        "error": False,
        "errorText": "",
        "additionalErrors": None,
    }


def _content_subjects(
    conn: Any,
    store_id: int,
    query: dict[str, list[str]],
) -> dict[str, Any]:
    name = str(_first_value(query, "name") or "").strip().lower()
    parent_id_raw = _first_value(query, "parentID")
    parent_id = _as_int(parent_id_raw) if parent_id_raw not in (None, "") else None
    limit = max(1, min(1000, _as_int(_first_value(query, "limit"), 30)))
    offset = max(0, _as_int(_first_value(query, "offset"), 0))
    rows = conn.execute(
        """
        SELECT subject_id, parent_id, subject_name, parent_name
        FROM categories
        WHERE store_id = ?
        ORDER BY subject_id
        """,
        (store_id,),
    ).fetchall()
    if name:
        rows = [
            row
            for row in rows
            if name in str(row["subject_name"] or "").lower()
            or name in str(row["parent_name"] or "").lower()
        ]
    if parent_id is not None:
        rows = [row for row in rows if int(row["parent_id"] or 0) == parent_id]
    page = rows[offset : offset + limit]
    return {
        "data": [
            {
                "subjectID": int(row["subject_id"]),
                "parentID": int(row["parent_id"] or 0),
                "subjectName": row["subject_name"],
                "parentName": row["parent_name"],
            }
            for row in page
        ],
        "error": False,
        "errorText": "",
        "additionalErrors": None,
    }


def _content_charcs(conn: Any, store_id: int, subject_id: int) -> dict[str, Any]:
    subject = conn.execute(
        "SELECT subject_name FROM categories WHERE store_id = ? AND subject_id = ?",
        (store_id, subject_id),
    ).fetchone()
    data = []
    if subject is not None:
        for characteristic in seed_data.CHARACTERISTICS:
            data.append(
                {
                    "charcID": characteristic["charcID"],
                    "subjectName": subject["subject_name"],
                    "subjectID": subject_id,
                    "name": characteristic["name"],
                    "required": characteristic["required"],
                    "unitName": characteristic["unitName"],
                    "maxCount": characteristic["maxCount"],
                    "popular": characteristic["popular"],
                    "charcType": characteristic["charcType"],
                    "hasFilter": characteristic["hasFilter"],
                    "isVariable": characteristic["isVariable"],
                }
            )
    return {
        "data": data,
        "error": False,
        "errorText": "",
        "additionalErrors": None,
    }


def _content_brands(
    conn: Any,
    store_id: int,
    query: dict[str, list[str]],
) -> tuple[int, str, bytes, dict[str, str]]:
    subject_raw = _first_value(query, "subjectId")
    if subject_raw in (None, ""):
        return bad_request("subjectId is required")
    subject_id = _as_int(subject_raw)
    rows = conn.execute(
        "SELECT DISTINCT brand FROM cards WHERE store_id = ? AND subject_id = ? ORDER BY brand",
        (store_id, subject_id),
    ).fetchall()
    brands = []
    for row in rows:
        brand = seed_data.BRAND_BY_NAME.get(str(row["brand"] or ""))
        if brand is not None:
            brands.append(
                {
                    "id": brand["id"],
                    "logoUrl": brand["logoUrl"],
                    "name": brand["name"],
                }
            )
    return json_response({"brands": brands, "total": len(brands)})


def _price_raw(row: Any) -> dict[str, Any]:
    raw = _json_value(row["raw"], None)
    if isinstance(raw, dict):
        return raw
    return {
        "nmID": int(row["nm_id"]),
        "sizeID": int(row["size_id"] or 0),
        "price": int(row["price"]),
        "currencyIsoCode4217": row["currency"],
        "discount": int(row["discount"]),
        "clubDiscount": int(row["club_discount"]),
    }


def _price_items(
    conn: Any,
    store_id: int,
    nm_ids: list[int] | None,
    filter_nm: int | None,
) -> list[dict[str, Any]]:
    if filter_nm is not None:
        nm_ids = [filter_nm]
    if nm_ids is not None:
        if not nm_ids:
            return []
        placeholders = ",".join("?" for _ in nm_ids)
        cards = conn.execute(
            f"SELECT * FROM cards WHERE store_id = ? AND nm_id IN ({placeholders}) ORDER BY nm_id",
            (store_id, *nm_ids),
        ).fetchall()
    else:
        cards = conn.execute(
            "SELECT * FROM cards WHERE store_id = ? ORDER BY nm_id",
            (store_id,),
        ).fetchall()
    result: list[dict[str, Any]] = []
    for card in cards:
        prices = conn.execute(
            """
            SELECT * FROM prices
            WHERE store_id = ? AND nm_id = ?
            ORDER BY size_id
            """,
            (store_id, card["nm_id"]),
        ).fetchall()
        if not prices:
            continue
        sizes = []
        for price in prices:
            raw = _price_raw(price)
            sizes.append(
                {
                    "sizeID": int(price["size_id"] or 0),
                    "price": int(price["price"]),
                    "discountedPrice": raw.get(
                        "discountedPrice",
                        round(float(price["price"]) * (1 - int(price["discount"]) / 100), 2),
                    ),
                    "clubDiscountedPrice": raw.get(
                        "clubDiscountedPrice",
                        round(
                            float(price["price"])
                            * (1 - int(price["discount"]) / 100)
                            * (1 - int(price["club_discount"]) / 100),
                            2,
                        ),
                    ),
                    "techSizeName": raw.get("techSizeName") or "",
                }
            )
        first = _price_raw(prices[0])
        result.append(
            {
                "nmID": int(card["nm_id"]),
                "vendorCode": card["vendor_code"],
                "sizes": sizes,
                "currencyIsoCode4217": card["currency"] if "currency" in card.keys() else "RUB",
                "discount": int(first.get("discount", prices[0]["discount"])),
                "clubDiscount": int(first.get("clubDiscount", prices[0]["club_discount"])),
                "editableSizePrice": False,
                "wholesaleDiscountThreshold": [],
            }
        )
    return result


def _size_goods(conn: Any, store_id: int, nm_id: int) -> list[dict[str, Any]]:
    card = conn.execute(
        "SELECT * FROM cards WHERE store_id = ? AND nm_id = ?",
        (store_id, nm_id),
    ).fetchone()
    if card is None:
        return []
    prices = conn.execute(
        "SELECT * FROM prices WHERE store_id = ? AND nm_id = ? ORDER BY size_id",
        (store_id, nm_id),
    ).fetchall()
    result = []
    for price in prices:
        raw = _price_raw(price)
        result.append(
            {
                "nmID": nm_id,
                "sizeID": int(price["size_id"] or 0),
                "vendorCode": card["vendor_code"],
                "price": int(price["price"]),
                "currencyIsoCode4217": price["currency"],
                "discountedPrice": raw.get(
                    "discountedPrice",
                    round(float(price["price"]) * (1 - int(price["discount"]) / 100), 2),
                ),
                "clubDiscountedPrice": raw.get(
                    "clubDiscountedPrice",
                    round(
                        float(price["price"])
                        * (1 - int(price["discount"]) / 100)
                        * (1 - int(price["club_discount"]) / 100),
                        2,
                    ),
                ),
                "discount": int(price["discount"]),
                "clubDiscount": int(price["club_discount"]),
                "techSizeName": raw.get("techSizeName") or "",
                "editableSizePrice": False,
            }
        )
    return result


def _warehouse_list(conn: Any, store_id: int, kind: str) -> list[dict[str, Any]]:
    rows = conn.execute(
        "SELECT raw FROM warehouses WHERE store_id = ? AND kind = ? ORDER BY warehouse_id",
        (store_id, kind),
    ).fetchall()
    result = []
    for row in rows:
        raw = _json_value(row["raw"], None)
        if isinstance(raw, dict):
            result.append(raw)
    return result


def _fbs_stocks(
    conn: Any,
    store_id: int,
    warehouse_id: int,
    chrt_ids: list[int],
) -> list[dict[str, Any]]:
    warehouse = conn.execute(
        "SELECT * FROM warehouses WHERE store_id = ? AND warehouse_id = ? AND kind = 'seller'",
        (store_id, warehouse_id),
    ).fetchone()
    if warehouse is None:
        return []
    rows = conn.execute(
        "SELECT chrt_id, amount FROM stocks WHERE store_id = ? AND warehouse_id = ?",
        (store_id, warehouse_id),
    ).fetchall()
    amounts = {int(row["chrt_id"]): int(row["amount"]) for row in rows}
    return [{"chrtId": int(chrt_id), "amount": amounts.get(int(chrt_id), 0)} for chrt_id in chrt_ids]


def _inventory_items(
    conn: Any,
    store_id: int,
    kind: str,
    body: dict[str, Any],
) -> list[dict[str, Any]]:
    nm_ids = set(_body_list(body, "nmIds"))
    chrt_ids = set(_body_list(body, "chrtIds"))
    limit = max(1, min(250000, _as_int(body.get("limit"), 250000)))
    offset = max(0, _as_int(body.get("offset"), 0))
    rows = conn.execute(
        """
        SELECT stocks.*, warehouses.warehouse_id, warehouses.name AS warehouse_name,
               warehouses.region_name, warehouses.country_name
        FROM stocks
        JOIN warehouses ON warehouses.store_id = stocks.store_id
            AND warehouses.warehouse_id = stocks.warehouse_id
        WHERE stocks.store_id = ? AND warehouses.kind = ?
        ORDER BY stocks.nm_id, stocks.chrt_id, stocks.warehouse_id
        """,
        (store_id, kind),
    ).fetchall()
    items = []
    for row in rows:
        if nm_ids and int(row["nm_id"]) not in nm_ids:
            continue
        if chrt_ids and int(row["chrt_id"]) not in chrt_ids:
            continue
        item = {
            "nmId": int(row["nm_id"]),
            "chrtId": int(row["chrt_id"]),
            "warehouseId": int(row["warehouse_id"]),
            "warehouseName": row["warehouse_name"],
            "regionName": row["region_name"] or "",
            "countryName": row["country_name"] or "Россия",
            "cargoType": row["cargo_type"] or "",
            "quantity": int(row["amount"]),
        }
        if kind == "wb":
            item["inWayToClient"] = int(row["in_way_to_client"])
            item["inWayFromClient"] = int(row["in_way_from_client"])
        items.append(item)
    return items[offset : offset + limit]


def _parse_dt(value: Any) -> datetime | None:
    parsed = db.parse_datetime(value)
    return parsed


def _filter_fields(item: dict[str, Any], fields: list[str]) -> dict[str, Any]:
    if not fields:
        return item
    return {key: item[key] for key in fields if key in item}


def _fbs_order_payload(row: Any) -> dict[str, Any]:
    raw = _json_value(row["raw"], None)
    if isinstance(raw, dict):
        return raw
    return {
        "id": int(row["order_id"]),
        "rid": row["srid"],
        "orderUid": row["order_uid"],
        "article": row["article"] or row["vendor_code"],
        "createdAt": row["created_at"],
        "nmId": int(row["nm_id"]),
        "chrtId": int(row["chrt_id"] or 0),
        "warehouseId": int(row["warehouse_id"] or 0),
        "officeId": int(row["office_id"] or 0),
        "price": int(round(float(row["price"] or 0) * 100)),
        "convertedPrice": int(round(float(row["converted_price"] or 0) * 100)),
        "currencyCode": 643,
        "convertedCurrencyCode": 643,
        "cargoType": 1,
        "crossBorderType": 0,
        "isZeroOrder": False,
        "deliveryType": "fbs",
        "options": {},
    }


def _fbs_new(conn: Any, store_id: int) -> list[dict[str, Any]]:
    rows = conn.execute(
        """
        SELECT * FROM orders
        WHERE store_id = ? AND supplier_status = 'new'
        ORDER BY order_id
        """,
        (store_id,),
    ).fetchall()
    return [_fbs_order_payload(row) for row in rows]


def _fbs_list(
    conn: Any,
    store_id: int,
    query: dict[str, list[str]],
) -> tuple[int, str, bytes, dict[str, str]]:
    limit_raw = _first_value(query, "limit")
    next_raw = _first_value(query, "next")
    if limit_raw in (None, "") or next_raw in (None, ""):
        return bad_request("limit and next are required")
    limit = max(1, min(1000, _as_int(limit_raw, 100)))
    offset = max(0, _as_int(next_raw, 0))
    date_from_raw = _first_value(query, "dateFrom")
    date_to_raw = _first_value(query, "dateTo")
    date_from = _as_int(date_from_raw) if date_from_raw not in (None, "") else None
    date_to = _as_int(date_to_raw) if date_to_raw not in (None, "") else None
    rows = conn.execute(
        "SELECT * FROM orders WHERE store_id = ? ORDER BY order_id",
        (store_id,),
    ).fetchall()
    filtered = []
    for row in rows:
        created = _parse_dt(row["created_at"])
        if created is None:
            continue
        if date_from is not None and int(created.timestamp()) < date_from:
            continue
        if date_to is not None and int(created.timestamp()) > date_to:
            continue
        filtered.append(row)
    page = filtered[offset : offset + limit]
    next_offset = offset + len(page)
    return json_response(
        {
            "next": next_offset if next_offset < len(filtered) else 0,
            "orders": [_fbs_order_payload(row) for row in page],
        }
    )


def _fbs_status(
    conn: Any,
    store_id: int,
    body: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    ids = _body_list(body, "orders")
    if not ids:
        return bad_request("orders is required")
    result = []
    for order_id in ids:
        row = conn.execute(
            "SELECT * FROM orders WHERE store_id = ? AND order_id = ?",
            (store_id, order_id),
        ).fetchone()
        if row is None:
            continue
        supplier = row["supplier_status"] or row["status"] or ""
        result.append(
            {
                "id": int(row["order_id"]),
                "isCancellable": supplier in {"new", "confirm"},
                "isTransferable": False,
                "supplierStatus": supplier,
                "wbStatus": row["wb_status"] or "waiting",
            }
        )
    return json_response({"orders": result})


def _order_feed(
    conn: Any,
    store_id: int,
    body: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    selected = body.get("selectedPeriod") if isinstance(body.get("selectedPeriod"), dict) else {}
    start = _parse_dt(selected.get("start"))
    if start is None:
        return bad_request("selectedPeriod.start is required")
    end = _parse_dt(selected.get("end")) or utcnow()
    if end < start:
        return bad_request("selectedPeriod.end must not be before start")
    if start < utcnow() - timedelta(days=31):
        return bad_request("period is limited to the last 31 days")
    nm_ids = set(_body_list(body, "nmIds"))
    subject_ids = set(_body_list(body, "subjectIds"))
    brands = {str(value) for value in (body.get("brandNames") or [])}
    tag_ids = set(_body_list(body, "tagIds"))
    pagination = body.get("pagination") if isinstance(body.get("pagination"), dict) else {}
    offset = max(0, _as_int(pagination.get("offset"), 0))
    limit = max(1, min(10000, _as_int(pagination.get("limit"), 50)))
    rows = conn.execute(
        """
        SELECT order_feed.*, cards.subject_id, cards.brand, cards.tags
        FROM order_feed
        LEFT JOIN cards ON cards.store_id = order_feed.store_id AND cards.nm_id = order_feed.nm_id
        WHERE order_feed.store_id = ?
        ORDER BY order_feed.updated_at DESC
        """,
        (store_id,),
    ).fetchall()
    filtered = []
    for row in rows:
        updated = _parse_dt(row["updated_at"] or row["status_at"])
        if updated is None or updated < start or updated > end:
            continue
        if nm_ids and int(row["nm_id"] or 0) not in nm_ids:
            continue
        if subject_ids and int(row["subject_id"] or 0) not in subject_ids:
            continue
        if brands and str(row["brand"] or "") not in brands:
            continue
        if tag_ids:
            tags = _json_value(row["tags"], [])
            if not tag_ids.intersection({_as_int(tag.get("id")) for tag in tags if isinstance(tag, dict)}):
                continue
        filtered.append(row)
    page = filtered[offset : offset + limit]
    snapshot = str(pagination.get("snapshotTime") or iso(utcnow()))
    orders = []
    for row in page:
        raw = _json_value(row["raw"], None)
        if isinstance(raw, dict):
            orders.append(raw)
    return json_response({"snapshotTime": snapshot, "currency": "RUB", "orders": orders})


def _finance_reports(
    conn: Any,
    store_id: int,
    body: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    date_from = _parse_dt(body.get("dateFrom"))
    date_to = _parse_dt(body.get("dateTo"))
    if date_from is None or date_to is None:
        return bad_request("dateFrom and dateTo are required")
    if date_to < date_from:
        return bad_request("dateTo must not be before dateFrom")
    period = str(body.get("period") or "weekly")
    limit = max(1, min(1000, _as_int(body.get("limit"), 1000)))
    offset = max(0, _as_int(body.get("offset"), 0))
    rows = conn.execute(
        """
        SELECT * FROM finance_reports
        WHERE store_id = ? AND period = ? AND date_from >= ? AND date_to <= ?
        ORDER BY date_from, report_id
        """,
        (store_id, period, date_from.date().isoformat(), date_to.date().isoformat()),
    ).fetchall()
    page = rows[offset : offset + limit]
    if not page:
        return no_content()
    result = []
    for row in page:
        raw = _json_value(row["raw"], None)
        if isinstance(raw, dict):
            result.append(raw)
    return json_response(result)


def _finance_detail_rows(
    conn: Any,
    store_id: int,
    report_ids: list[int] | None,
    body: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    rrd_id = max(0, _as_int(body.get("rrdId"), 0))
    limit = max(1, min(100000, _as_int(body.get("limit"), 100000)))
    fields = [str(value) for value in (body.get("fields") or []) if value]
    if report_ids is not None:
        if not report_ids:
            return no_content()
        placeholders = ",".join("?" for _ in report_ids)
        rows = conn.execute(
            f"""
            SELECT * FROM finance_details
            WHERE store_id = ? AND report_id IN ({placeholders}) AND rrd_id > ?
            ORDER BY rrd_id LIMIT ?
            """,
            (store_id, *report_ids, rrd_id, limit),
        ).fetchall()
    else:
        rows = conn.execute(
            """
            SELECT * FROM finance_details
            WHERE store_id = ? AND rrd_id > ?
            ORDER BY rrd_id LIMIT ?
            """,
            (store_id, rrd_id, limit),
        ).fetchall()
    if not rows:
        return no_content()
    result = []
    for row in rows:
        raw = _json_value(row["raw"], None)
        if isinstance(raw, dict):
            result.append(_filter_fields(raw, fields))
    return json_response(result)


def _finance_detail_report(
    conn: Any,
    store_id: int,
    report_id: int,
    body: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    report = conn.execute(
        "SELECT id FROM finance_reports WHERE store_id = ? AND report_id = ?",
        (store_id, report_id),
    ).fetchone()
    if report is None:
        return not_found("report not found")
    return _finance_detail_rows(conn, store_id, [report_id], body)


def _finance_detail_period(
    conn: Any,
    store_id: int,
    body: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    date_from = _parse_dt(body.get("dateFrom"))
    date_to = _parse_dt(body.get("dateTo"))
    if date_from is None or date_to is None:
        return bad_request("dateFrom and dateTo are required")
    period = str(body.get("period") or "weekly")
    reports = conn.execute(
        """
        SELECT report_id FROM finance_reports
        WHERE store_id = ? AND period = ? AND date_from >= ? AND date_to <= ?
        ORDER BY report_id
        """,
        (store_id, period, date_from.date().isoformat(), date_to.date().isoformat()),
    ).fetchall()
    return _finance_detail_rows(conn, store_id, [int(row["report_id"]) for row in reports], body)


def _balance(conn: Any, store_id: int) -> tuple[int, str, bytes, dict[str, str]]:
    row = conn.execute(
        "SELECT currency, current, for_withdraw FROM finance_balance WHERE store_id = ?",
        (store_id,),
    ).fetchone()
    if row is None:
        return json_response({"currency": "RUB", "current": 0, "for_withdraw": 0})
    return json_response(
        {
            "currency": row["currency"],
            "current": float(row["current"]),
            "for_withdraw": float(row["for_withdraw"]),
        }
    )


def _claims(
    conn: Any,
    store_id: int,
    query: dict[str, list[str]],
) -> tuple[int, str, bytes, dict[str, str]]:
    archive_raw = str(_first_value(query, "is_archive") or "false").lower()
    archive = archive_raw in {"1", "true", "yes"}
    claim_id = str(_first_value(query, "id") or "")
    nm_raw = _first_value(query, "nm_id")
    nm_id = _as_int(nm_raw) if nm_raw not in (None, "") else None
    limit = max(1, min(200, _as_int(_first_value(query, "limit"), 50)))
    offset = max(0, _as_int(_first_value(query, "offset"), 0))
    rows = conn.execute(
        "SELECT * FROM return_claims WHERE store_id = ? AND is_archive = ? ORDER BY id",
        (store_id, 1 if archive else 0),
    ).fetchall()
    filtered = []
    for row in rows:
        if claim_id and row["claim_id"] != claim_id:
            continue
        if nm_id is not None and int(row["nm_id"] or 0) != nm_id:
            continue
        filtered.append(row)
    page = filtered[offset : offset + limit]
    claims = []
    for row in page:
        raw = _json_value(row["raw"], None)
        if isinstance(raw, dict):
            claims.append(raw)
    return json_response({"claims": claims})


def _as_bool(value: Any, default: bool = False) -> bool:
    if value is None:
        return default
    if isinstance(value, bool):
        return value
    text = str(value).strip().lower()
    if text in {"true", "1", "yes"}:
        return True
    if text in {"false", "0", "no"}:
        return False
    return default


def _query_list(query: dict[str, Any], key: str) -> list[str]:
    raw = _first_value(query, key)
    if raw in (None, ""):
        return []
    return [part.strip() for part in str(raw).split(",") if part.strip()]


def _parse_date(value: Any) -> date | None:
    if value in (None, ""):
        return None
    try:
        return date.fromisoformat(str(value))
    except ValueError:
        return None


def _campaign_raw(row: Any) -> dict[str, Any]:
    raw = _json_value(row["raw"], None)
    return raw if isinstance(raw, dict) else {"advertId": int(row["advert_id"])}


def _promotion_count(conn: Any, store_id: int) -> tuple[int, str, bytes, dict[str, str]]:
    rows = conn.execute(
        "SELECT * FROM campaigns WHERE store_id = ? ORDER BY advert_id",
        (store_id,),
    ).fetchall()
    groups: dict[tuple[int, int], list[dict[str, Any]]] = {}
    for row in rows:
        raw = _campaign_raw(row)
        key = (_as_int(row["type"]), _as_int(row["status"]))
        groups.setdefault(key, []).append(
            {
                "advertId": int(row["advert_id"]),
                "changeTime": raw.get("timestamps", {}).get("updated") or row["start_date"],
            }
        )
    adverts = [
        {
            "type": type_value,
            "status": status_value,
            "count": len(items),
            "advert_list": items,
        }
        for (type_value, status_value), items in sorted(groups.items())
    ]
    return json_response({"adverts": adverts, "all": len(rows)})


def _adverts(
    conn: Any,
    store_id: int,
    query: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    rows = conn.execute(
        "SELECT * FROM campaigns WHERE store_id = ? ORDER BY advert_id",
        (store_id,),
    ).fetchall()
    advert_ids = {_as_int(value) for value in _query_list(query, "advertIds")}
    statuses = {_as_int(value) for value in _query_list(query, "statuses")}
    payment_type = str(_first_value(query, "paymentType") or "")
    if advert_ids:
        rows = [row for row in rows if int(row["advert_id"]) in advert_ids]
    if statuses:
        rows = [row for row in rows if _as_int(row["status"]) in statuses]
    if payment_type:
        rows = [row for row in rows if str(row["payment_type"] or "") == payment_type]
    offset = max(0, _as_int(_first_value(query, "next"), 0))
    limit = max(1, min(50, _as_int(_first_value(query, "limit"), 50)))
    page = rows[offset : offset + limit]
    return json_response(
        {
            "adverts": [_campaign_raw(row) for row in page],
            "next": str(offset + len(page)) if offset + len(page) < len(rows) else "",
        }
    )


def _fullstats(
    conn: Any,
    store_id: int,
    query: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    advert_ids = [_as_int(value) for value in _query_list(query, "advertIds")]
    begin = _parse_date(_first_value(query, "beginDate"))
    end = _parse_date(_first_value(query, "endDate"))
    if not advert_ids:
        return bad_request("advertIds is required")
    if begin is None or end is None:
        return bad_request("beginDate and endDate are required")
    if end < begin:
        return bad_request("endDate must not be before beginDate")
    if (end - begin).days > 31:
        return bad_request("period is limited to 31 days")
    placeholders = ",".join("?" for _ in advert_ids)
    rows = conn.execute(
        f"""
        SELECT * FROM ad_stats
        WHERE store_id = ? AND advert_id IN ({placeholders}) AND dt >= ? AND dt <= ?
        ORDER BY dt, advert_id, nm_id, placement, conversion_type
        """,
        (store_id, *advert_ids, begin.isoformat(), end.isoformat()),
    ).fetchall()
    result = []
    for row in rows:
        raw = _json_value(row["raw"], None)
        if isinstance(raw, dict):
            result.append(raw)
    return json_response({"rows": result})


def _upd(
    conn: Any,
    store_id: int,
    query: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    date_from = _parse_date(_first_value(query, "from"))
    date_to = _parse_date(_first_value(query, "to"))
    if date_from is None or date_to is None:
        return bad_request("from and to are required")
    if date_to < date_from:
        return bad_request("to must not be before from")
    if (date_to - date_from).days > 31:
        return bad_request("period is limited to 31 days")
    rows = conn.execute(
        """
        SELECT advert_id, dt, SUM(spend) AS spend
        FROM ad_stats
        WHERE store_id = ? AND dt >= ? AND dt <= ?
        GROUP BY advert_id, dt
        ORDER BY dt, advert_id
        """,
        (store_id, date_from.isoformat(), date_to.isoformat()),
    ).fetchall()
    campaigns = {
        int(row["advert_id"]): row
        for row in conn.execute(
            "SELECT * FROM campaigns WHERE store_id = ?",
            (store_id,),
        ).fetchall()
    }
    result = []
    for index, row in enumerate(rows):
        campaign = campaigns.get(int(row["advert_id"]))
        result.append(
            {
                "updNum": 100000 + index,
                "updTime": f"{row['dt']}T03:00:00Z",
                "updSum": int(round(float(row["spend"] or 0))),
                "advertId": int(row["advert_id"]),
                "campName": campaign["name"] if campaign is not None else "",
                "advertType": _as_int(campaign["type"]) if campaign is not None else 0,
                "paymentType": "Баланс",
                "advertStatus": _as_int(campaign["status"]) if campaign is not None else 0,
            }
        )
    return json_response(result)


def _budget(
    conn: Any,
    store_id: int,
    body: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    advert_ids = _body_list(body, "advertIds")
    if not advert_ids:
        return bad_request("advertIds is required")
    placeholders = ",".join("?" for _ in advert_ids)
    rows = conn.execute(
        f"SELECT * FROM campaigns WHERE store_id = ? AND advert_id IN ({placeholders}) ORDER BY advert_id",
        (store_id, *advert_ids),
    ).fetchall()
    return json_response(
        {
            "adverts": [
                {
                    "advertId": int(row["advert_id"]),
                    "currency": "RUB",
                    "total": int(round(float(row["budget"] or 0))),
                }
                for row in rows
            ]
        }
    )


def _promotion_balance(conn: Any, store_id: int) -> tuple[int, str, bytes, dict[str, str]]:
    row = conn.execute(
        "SELECT * FROM promotion_balances WHERE store_id = ?",
        (store_id,),
    ).fetchone()
    if row is None:
        return json_response(
            {
                "balance": 0,
                "net": 0,
                "currency": "RUB",
                "bonus": 0,
                "cashbacks": [],
            }
        )
    raw = _json_value(row["raw"], None)
    if isinstance(raw, dict):
        return json_response(raw)
    return json_response(
        {
            "balance": int(row["balance"] or 0),
            "net": int(row["net"] or 0),
            "currency": row["currency"] or "RUB",
            "bonus": int(row["bonus"] or 0),
            "cashbacks": _json_value(row["cashbacks"], []),
        }
    )


def _feedback_raw(row: Any) -> dict[str, Any]:
    raw = _json_value(row["raw"], None)
    if isinstance(raw, dict):
        return raw
    return {
        "id": row["feedback_id"],
        "text": row["text"] or "",
        "productValuation": int(row["product_valuation"] or 0),
        "createdDate": row["created_date"],
        "answer": {"text": row["answer"], "state": "wbRu", "editable": False}
        if row["answer"]
        else None,
    }


def _feedback_rows(
    conn: Any,
    store_id: int,
    *,
    is_answered: bool | None = None,
    nm_id: int | None = None,
    date_from: int | None = None,
    date_to: int | None = None,
    order: str = "dateDesc",
) -> list[Any]:
    rows = conn.execute(
        "SELECT * FROM feedbacks WHERE store_id = ?",
        (store_id,),
    ).fetchall()
    filtered = []
    for row in rows:
        if is_answered is not None and bool(row["is_answered"]) != is_answered:
            continue
        if nm_id is not None and int(row["nm_id"] or 0) != nm_id:
            continue
        created = _parse_dt(row["created_date"])
        if date_from is not None and (created is None or int(created.timestamp()) < date_from):
            continue
        if date_to is not None and (created is None or int(created.timestamp()) > date_to):
            continue
        filtered.append(row)
    filtered.sort(
        key=lambda row: row["created_date"] or "",
        reverse=order != "dateAsc",
    )
    return filtered


def _feedback_counts(conn: Any, store_id: int) -> tuple[int, int]:
    unanswered = conn.execute(
        "SELECT COUNT(*) FROM feedbacks WHERE store_id = ? AND is_answered = 0",
        (store_id,),
    ).fetchone()[0]
    archive = conn.execute(
        "SELECT COUNT(*) FROM feedbacks WHERE store_id = ? AND is_answered = 1",
        (store_id,),
    ).fetchone()[0]
    return int(unanswered), int(archive)


def _feedback_envelope(data: Any) -> tuple[int, str, bytes, dict[str, str]]:
    return json_response(
        {
            "data": data,
            "error": False,
            "errorText": "",
            "additionalErrors": None,
        }
    )


def _feedbacks(
    conn: Any,
    store_id: int,
    query: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    answered_raw = _first_value(query, "isAnswered")
    take_raw = _first_value(query, "take")
    skip_raw = _first_value(query, "skip")
    if answered_raw in (None, "") or take_raw in (None, "") or skip_raw in (None, ""):
        return bad_request("isAnswered, take and skip are required")
    take = _as_int(take_raw)
    skip = _as_int(skip_raw)
    if take < 1 or take > 5000:
        return bad_request("take must be between 1 and 5000")
    if skip < 0 or skip > 199990:
        return bad_request("skip must be between 0 and 199990")
    answered = _as_bool(answered_raw)
    order = str(_first_value(query, "order") or "dateDesc")
    if order not in {"dateAsc", "dateDesc"}:
        return bad_request("order must be dateAsc or dateDesc")
    nm_raw = _first_value(query, "nmId")
    nm_id = _as_int(nm_raw) if nm_raw not in (None, "") else None
    date_from = _as_int(_first_value(query, "dateFrom")) if _first_value(query, "dateFrom") not in (None, "") else None
    date_to = _as_int(_first_value(query, "dateTo")) if _first_value(query, "dateTo") not in (None, "") else None
    rows = _feedback_rows(
        conn,
        store_id,
        is_answered=answered,
        nm_id=nm_id,
        date_from=date_from,
        date_to=date_to,
        order=order,
    )
    page = rows[skip : skip + take]
    unanswered, archive = _feedback_counts(conn, store_id)
    return _feedback_envelope(
        {
            "countUnanswered": unanswered,
            "countArchive": archive,
            "feedbacks": [_feedback_raw(row) for row in page],
        }
    )


def _feedback_archive(
    conn: Any,
    store_id: int,
    query: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    take_raw = _first_value(query, "take")
    skip_raw = _first_value(query, "skip")
    if take_raw in (None, "") or skip_raw in (None, ""):
        return bad_request("take and skip are required")
    take = _as_int(take_raw)
    skip = _as_int(skip_raw)
    if take < 1 or take > 5000:
        return bad_request("take must be between 1 and 5000")
    if skip < 0:
        return bad_request("skip must not be negative")
    order = str(_first_value(query, "order") or "dateDesc")
    if order not in {"dateAsc", "dateDesc"}:
        return bad_request("order must be dateAsc or dateDesc")
    nm_raw = _first_value(query, "nmId")
    nm_id = _as_int(nm_raw) if nm_raw not in (None, "") else None
    rows = _feedback_rows(conn, store_id, is_answered=True, nm_id=nm_id, order=order)
    page = rows[skip : skip + take]
    return _feedback_envelope({"feedbacks": [_feedback_raw(row) for row in page]})


def _feedback_count(
    conn: Any,
    store_id: int,
    query: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    answered = _as_bool(_first_value(query, "isAnswered"), True)
    date_from = _as_int(_first_value(query, "dateFrom")) if _first_value(query, "dateFrom") not in (None, "") else None
    date_to = _as_int(_first_value(query, "dateTo")) if _first_value(query, "dateTo") not in (None, "") else None
    rows = _feedback_rows(
        conn,
        store_id,
        is_answered=answered,
        date_from=date_from,
        date_to=date_to,
    )
    return _feedback_envelope(len(rows))


def _feedback_count_unanswered(conn: Any, store_id: int) -> tuple[int, str, bytes, dict[str, str]]:
    rows = conn.execute(
        "SELECT created_date FROM feedbacks WHERE store_id = ? AND is_answered = 0",
        (store_id,),
    ).fetchall()
    today = utcnow().date()
    today_count = 0
    for row in rows:
        created = _parse_dt(row["created_date"])
        if created is not None and created.date() == today:
            today_count += 1
    rating_row = conn.execute(
        "SELECT rating FROM seller_ratings WHERE store_id = ?",
        (store_id,),
    ).fetchone()
    valuation = f"{float(rating_row['rating'] or 0):.1f}" if rating_row is not None else "0.0"
    return _feedback_envelope(
        {
            "countUnanswered": len(rows),
            "countUnansweredToday": today_count,
            "valuation": valuation,
        }
    )


def _feedback_get(
    conn: Any,
    store_id: int,
    query: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    feedback_id = str(_first_value(query, "id") or "")
    if not feedback_id:
        return bad_request("id is required")
    row = conn.execute(
        "SELECT * FROM feedbacks WHERE store_id = ? AND feedback_id = ?",
        (store_id, feedback_id),
    ).fetchone()
    if row is None:
        return not_found("feedback not found")
    return _feedback_envelope(_feedback_raw(row))


def _feedback_answer(
    conn: Any,
    store_id: int,
    body: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    feedback_id = str(body.get("id") or "")
    text = body.get("text")
    if not feedback_id:
        return bad_request("id is required")
    if not isinstance(text, str) or len(text) < 2 or len(text) > 5000:
        return bad_request("text must contain between 2 and 5000 characters")
    row = conn.execute(
        "SELECT * FROM feedbacks WHERE store_id = ? AND feedback_id = ?",
        (store_id, feedback_id),
    ).fetchone()
    if row is None:
        return no_content()
    raw = _feedback_raw(row)
    raw["answer"] = {"text": text, "state": "wbRu", "editable": True}
    conn.execute(
        """
        UPDATE feedbacks
        SET is_answered = 1, answer = ?, raw = ?
        WHERE store_id = ? AND feedback_id = ?
        """,
        (text, json.dumps(raw, ensure_ascii=False, separators=(",", ":")), store_id, feedback_id),
    )
    conn.commit()
    return no_content()


def _item_rating(
    conn: Any,
    store_id: int,
    body: dict[str, Any],
) -> tuple[int, str, bytes, dict[str, str]]:
    current = body.get("currentPeriod")
    if not isinstance(current, dict):
        return bad_request("currentPeriod is required")
    start = _parse_date(current.get("start"))
    end = _parse_date(current.get("end"))
    if start is None or end is None:
        return bad_request("currentPeriod.start and currentPeriod.end are required")
    if end < start:
        return bad_request("currentPeriod.end must not be before start")
    if start < utcnow().date() - timedelta(days=364):
        return bad_request("period is limited to 364 days")
    order_by = body.get("orderBy")
    if not isinstance(order_by, dict) or not order_by.get("field") or not order_by.get("mode"):
        return bad_request("orderBy.field and orderBy.mode are required")
    if "offset" not in body:
        return bad_request("offset is required")
    limit = max(1, min(1000, _as_int(body.get("limit"), 100)))
    offset = max(0, _as_int(body.get("offset"), 0))
    nm_ids = set(_body_list(body, "nmIds"))
    subject_ids = set(_body_list(body, "subjectIds"))
    brands = {str(value) for value in (body.get("brandNames") or [])}
    tag_ids = set(_body_list(body, "tagIds"))
    only_shadowed = _as_bool(body.get("onlyShadowedNms"), False)
    without_sales = _as_bool(body.get("isNotIncludeNmsWithoutSales"), False)
    rows = conn.execute(
        "SELECT * FROM item_ratings WHERE store_id = ? ORDER BY nm_id",
        (store_id,),
    ).fetchall()
    cards = {}
    for row in conn.execute(
        "SELECT nm_id, tags FROM cards WHERE store_id = ?",
        (store_id,),
    ).fetchall():
        cards[int(row["nm_id"])] = row["tags"]
    filtered = []
    for row in rows:
        raw = _json_value(row["raw"], None)
        if not isinstance(raw, dict):
            continue
        if nm_ids and int(row["nm_id"]) not in nm_ids:
            continue
        if subject_ids and int(raw.get("subjectId") or 0) not in subject_ids:
            continue
        if brands and str(raw.get("brandName") or "") not in brands:
            continue
        if tag_ids:
            tags = _json_value(cards.get(int(row["nm_id"])), [])
            ids = {_as_int(tag.get("id")) for tag in tags if isinstance(tag, dict)}
            if not tag_ids.intersection(ids):
                continue
        if only_shadowed and not bool(raw.get("isShadowed")):
            continue
        if without_sales and int(raw.get("feedbackCount", {}).get("current") or 0) <= 0:
            continue
        filtered.append(raw)
    field = str(order_by.get("field") or "")
    mode = str(order_by.get("mode") or "desc")
    reverse = mode != "asc"

    def sort_value(item: dict[str, Any]) -> Any:
        if field == "feedbackRating":
            return float(item.get("feedbackRating", {}).get("current") or 0)
        if field == "feedbackCount":
            return int(item.get("feedbackCount", {}).get("current") or 0)
        if field in {"fiveStar", "fourStar", "threeStar", "twoStar", "oneStar"}:
            return int(item.get(field, {}).get("current") or 0)
        if field == "disqualified":
            return int(item.get("disqualified") or 0)
        return 0

    filtered.sort(key=sort_value, reverse=reverse)
    page = filtered[offset : offset + limit]
    seller = conn.execute(
        "SELECT raw FROM seller_ratings WHERE store_id = ?",
        (store_id,),
    ).fetchone()
    seller_raw = _json_value(seller["raw"], {}) if seller is not None else {}
    return json_response(
        {
            "data": {
                "sellerRating": seller_raw.get("sellerRating", {"current": 0}),
                "feedbackIncrease": seller_raw.get(
                    "feedbackIncrease",
                    {
                        "current": 0,
                        "total": 0,
                        "dynamics": 0,
                        "fiveStar": {"current": 0, "total": 0},
                        "fourStar": {"current": 0, "total": 0},
                        "threeStar": {"current": 0, "total": 0},
                        "twoStar": {"current": 0, "total": 0},
                        "oneStar": {"current": 0, "total": 0},
                    },
                ),
                "items": page,
            }
        }
    )


def dispatch(
    method: str,
    path: str,
    query: dict[str, list[str]],
    body: dict[str, Any],
    headers: Any,
    db_path: Path,
) -> tuple[int, str, bytes, dict[str, str]]:
    if path == "/":
        return json_response(
            {
                "service": "mock-wb",
                "stage": db.STAGE,
                "health": "/__mock/health",
                "reset": "/__mock/reset",
                "hosts": [
                    {"host": host, "api": meta["api"], "category": meta["category"]}
                    for host, meta in HOSTS.items()
                ],
                "tokens": "docker compose exec mock-wb python3 seed.py --show-tokens",
            }
        )
    if path == "/__mock/health":
        if method != "GET":
            return method_not_allowed("GET")
        return json_response(health_payload(db_path))
    if path == "/__mock/reset":
        if method != "POST":
            return method_not_allowed("POST")
        db.reset_database(db_path)
        return json_response({"status": "reset", "service": "mock-wb"})

    host = request_host(headers)
    meta = HOSTS.get(host)
    if meta is None:
        return not_found("unknown host: " + (host or "<empty>"))

    if path == "/ping":
        if method != "GET":
            return method_not_allowed("GET")
        conn = db.connect(db_path)
        try:
            auth, error = authenticate(conn, headers, category=meta["category"])
            if error is not None:
                return error
            assert auth is not None
            return json_response({"Status": "OK", "TS": iso(utcnow())})
        finally:
            conn.close()

    if path == "/api/v1/seller-info":
        if meta["api"] != "general":
            return not_found("seller-info is available on the common API host")
        if method != "GET":
            return method_not_allowed("GET")
        conn = db.connect(db_path)
        try:
            auth, error = authenticate(conn, headers)
            if error is not None:
                return error
            assert auth is not None
            store = auth["store"]
            return json_response(
                {
                    "name": store["seller_name"],
                    "sid": store["sid"],
                    "tin": store["tin"],
                    "country": store["country"],
                }
            )
        finally:
            conn.close()

    if meta["api"] in {"content", "prices", "marketplace", "analytics", "finance", "returns", "promotion", "questions"}:
        conn = db.connect(db_path)
        try:
            auth, error = authenticate(conn, headers, category=meta["category"])
            if error is not None:
                return error
            assert auth is not None
            store_id = int(auth["store"]["id"])

            if meta["api"] == "content":
                if path == "/content/v2/get/cards/list":
                    if method != "POST":
                        return method_not_allowed("POST")
                    return json_response(_cards_payload(conn, store_id, body))
                if path == "/content/v2/object/parent/all":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return json_response(_content_parents(conn, store_id))
                if path == "/content/v2/object/all":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return json_response(_content_subjects(conn, store_id, query))
                if path == "/api/content/v1/brands":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _content_brands(conn, store_id, query)
                match = re.fullmatch(r"/content/v2/object/charcs/(\d+)", path)
                if match is not None:
                    if method != "GET":
                        return method_not_allowed("GET")
                    return json_response(_content_charcs(conn, store_id, int(match.group(1))))

            if meta["api"] == "prices":
                if path == "/api/v2/list/goods/filter":
                    if method == "GET":
                        filter_nm_raw = _first_value(query, "filterNmID")
                        filter_nm = _as_int(filter_nm_raw) if filter_nm_raw not in (None, "") else None
                        limit = max(1, min(1000, _as_int(_first_value(query, "limit"), 1000)))
                        offset = max(0, _as_int(_first_value(query, "offset"), 0))
                        items = _price_items(conn, store_id, None, filter_nm)
                        return json_response(
                            {
                                "data": {"listGoods": items[offset : offset + limit]},
                                "error": False,
                                "errorText": "",
                            }
                        )
                    if method == "POST":
                        nm_list = _body_list(body, "nmList")
                        if not nm_list:
                            return bad_request("nmList is required")
                        return json_response(
                            {
                                "data": {"listGoods": _price_items(conn, store_id, nm_list, None)},
                                "error": False,
                                "errorText": "",
                            }
                        )
                    return method_not_allowed("GET, POST")
                if path == "/api/v2/list/goods/size/nm":
                    if method != "GET":
                        return method_not_allowed("GET")
                    nm_id_raw = _first_value(query, "nmID")
                    if nm_id_raw in (None, ""):
                        return bad_request("nmID is required")
                    limit = max(1, min(1000, _as_int(_first_value(query, "limit"), 1000)))
                    offset = max(0, _as_int(_first_value(query, "offset"), 0))
                    items = _size_goods(conn, store_id, _as_int(nm_id_raw))
                    return json_response(
                        {
                            "data": {"listGoods": items[offset : offset + limit]},
                            "error": False,
                            "errorText": "",
                        }
                    )

            if meta["api"] == "marketplace":
                if path == "/api/v3/orders/new":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return json_response({"orders": _fbs_new(conn, store_id)})
                if path == "/api/v3/orders":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _fbs_list(conn, store_id, query)
                if path == "/api/v3/orders/status":
                    if method != "POST":
                        return method_not_allowed("POST")
                    return _fbs_status(conn, store_id, body)
                if path == "/api/v3/warehouses":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return json_response(_warehouse_list(conn, store_id, "seller"))
                if path == "/api/v3/offices":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return json_response(_warehouse_list(conn, store_id, "wb"))
                match = re.fullmatch(r"/api/v3/stocks/(\d+)", path)
                if match is not None:
                    if method != "POST":
                        return method_not_allowed("POST")
                    warehouse_id = int(match.group(1))
                    warehouse = conn.execute(
                        "SELECT id FROM warehouses WHERE store_id = ? AND warehouse_id = ? AND kind = 'seller'",
                        (store_id, warehouse_id),
                    ).fetchone()
                    if warehouse is None:
                        return not_found("warehouse not found")
                    chrt_ids = _body_list(body, "chrtIds")
                    if not chrt_ids:
                        return bad_request("chrtIds is required")
                    return json_response(
                        {"stocks": _fbs_stocks(conn, store_id, warehouse_id, chrt_ids)}
                    )

            if meta["api"] == "analytics":
                if path == "/api/analytics/v2/item-rating":
                    if method != "POST":
                        return method_not_allowed("POST")
                    return _item_rating(conn, store_id, body)
                if path == "/api/analytics/v1/order-feed":
                    if method != "POST":
                        return method_not_allowed("POST")
                    return _order_feed(conn, store_id, body)
                if path == "/api/analytics/v1/stocks-report/wb-warehouses":
                    if method != "POST":
                        return method_not_allowed("POST")
                    return json_response(
                        {"data": {"items": _inventory_items(conn, store_id, "wb", body)}}
                    )
                if path == "/api/analytics/v1/stocks-report/seller-warehouses":
                    if method != "POST":
                        return method_not_allowed("POST")
                    return json_response(
                        {"data": {"items": _inventory_items(conn, store_id, "seller", body)}}
                    )

            if meta["api"] == "finance":
                if path == "/api/v1/account/balance":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _balance(conn, store_id)
                if path == "/api/finance/v1/sales-reports/list":
                    if method != "POST":
                        return method_not_allowed("POST")
                    return _finance_reports(conn, store_id, body)
                if path == "/api/finance/v1/sales-reports/detailed":
                    if method != "POST":
                        return method_not_allowed("POST")
                    return _finance_detail_period(conn, store_id, body)
                match = re.fullmatch(r"/api/finance/v1/sales-reports/detailed/(\d+)", path)
                if match is not None:
                    if method != "POST":
                        return method_not_allowed("POST")
                    return _finance_detail_report(conn, store_id, int(match.group(1)), body)

            if meta["api"] == "returns":
                if path == "/api/v1/claims":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _claims(conn, store_id, query)

            if meta["api"] == "promotion":
                if path == "/adv/v1/promotion/count":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _promotion_count(conn, store_id)
                if path == "/api/advert/v3/adverts":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _adverts(conn, store_id, query)
                if path == "/api/advert/v4/fullstats":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _fullstats(conn, store_id, query)
                if path == "/adv/v1/upd":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _upd(conn, store_id, query)
                if path == "/api/advert/v2/budget":
                    if method != "POST":
                        return method_not_allowed("POST")
                    return _budget(conn, store_id, body)
                if path == "/adv/v1/balance":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _promotion_balance(conn, store_id)

            if meta["api"] == "questions":
                if path == "/api/v1/feedbacks":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _feedbacks(conn, store_id, query)
                if path == "/api/v1/feedbacks/count-unanswered":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _feedback_count_unanswered(conn, store_id)
                if path == "/api/v1/feedbacks/count":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _feedback_count(conn, store_id, query)
                if path == "/api/v1/feedbacks/archive":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _feedback_archive(conn, store_id, query)
                if path == "/api/v1/feedbacks/answer":
                    if method not in {"POST", "PATCH"}:
                        return method_not_allowed("POST, PATCH")
                    write_auth, write_error = authenticate(
                        conn,
                        headers,
                        category=meta["category"],
                        write=True,
                    )
                    if write_error is not None:
                        return write_error
                    return _feedback_answer(conn, store_id, body)
                if path == "/api/v1/feedback":
                    if method != "GET":
                        return method_not_allowed("GET")
                    return _feedback_get(conn, store_id, query)
        finally:
            conn.close()

    return not_found()


class MockWBHTTPServer(ThreadingHTTPServer):
    daemon_threads = True

    def __init__(
        self,
        server_address: tuple[str, int],
        request_handler: type[BaseHTTPRequestHandler],
        db_path: Path,
    ):
        super().__init__(server_address, request_handler)
        self.db_path = Path(db_path)


class MockWBHandler(BaseHTTPRequestHandler):
    server_version = "MockWB/0.1"
    protocol_version = "HTTP/1.1"

    def log_message(self, fmt: str, *args: Any) -> None:
        if os.environ.get("MOCK_WB_QUIET"):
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
            status, content_type, payload, extra_headers = bad_request("invalid JSON body")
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
            except Exception as exc:  # noqa: BLE001 - a mock should return a useful error
                status, content_type, payload, extra_headers = problem_response(
                    500,
                    f"Mock WB server error: {type(exc).__name__}: {exc}",
                )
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

    def do_PUT(self) -> None:  # noqa: N802
        self._handle("PUT")

    def do_PATCH(self) -> None:  # noqa: N802
        self._handle("PATCH")

    def do_DELETE(self) -> None:  # noqa: N802
        self._handle("DELETE")

    def do_OPTIONS(self) -> None:  # noqa: N802
        self.send_response(204)
        self.send_header("Allow", "GET, POST, PUT, PATCH, DELETE, OPTIONS")
        self.send_header("Content-Length", "0")
        self.end_headers()


def main() -> None:
    db_path = Path(os.environ.get("MOCK_WB_DB", str(db.DEFAULT_DB_PATH)))
    host = os.environ.get("MOCK_WB_HOST", "0.0.0.0")
    port = int(os.environ.get("MOCK_WB_PORT", "8090"))
    db.ensure_database(db_path)
    server = MockWBHTTPServer((host, port), MockWBHandler, db_path)
    print(f"Mock Wildberries API listening on http://{host}:{port}", flush=True)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        server.server_close()


if __name__ == "__main__":
    main()
