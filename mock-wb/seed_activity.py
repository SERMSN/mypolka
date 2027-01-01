from __future__ import annotations

import json
import random
import uuid
from datetime import date, datetime, time, timedelta, timezone
from typing import Any

ACTIVITY_SEED = 20270103
ACTIVITY_DAYS = 30
MIN_ORDERS_PER_DAY = 18
MAX_ORDERS_PER_DAY = 28
RETURN_MIN_AGE_DAYS = 2

DESTINATIONS = [
    ("Москва", "Центральный"),
    ("Санкт-Петербург", "Северо-Западный"),
    ("Казань", "Приволжский"),
    ("Новосибирск", "Сибирский"),
    ("Екатеринбург", "Уральский"),
    ("Краснодар", "Южный"),
]

CANCEL_TYPES = ["app", "receipt", "expire", "other"]


def iso(value: datetime) -> str:
    return value.astimezone(timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z")


def _json(value: Any) -> str:
    return json.dumps(value, ensure_ascii=False, separators=(",", ":"))


def _money(value: float) -> str:
    return f"{value:.2f}"


def _status_for_days(days_ago: int, rng: random.Random) -> str:
    if days_ago == 0:
        weights = [("created", 70), ("buyout", 18), ("cancel", 7), ("return", 3), ("returnDefective", 2)]
    elif days_ago <= 2:
        weights = [("created", 30), ("buyout", 50), ("cancel", 10), ("return", 7), ("returnDefective", 3)]
    elif days_ago <= 6:
        weights = [("created", 5), ("buyout", 75), ("cancel", 8), ("return", 10), ("returnDefective", 2)]
    else:
        weights = [("buyout", 78), ("cancel", 8), ("return", 10), ("returnDefective", 4)]
    return rng.choices([item[0] for item in weights], weights=[item[1] for item in weights], k=1)[0]


def _supplier_status(status: str) -> tuple[str, str, bool, bool]:
    if status == "created":
        return "new", "waiting", True, False
    if status == "buyout":
        return "complete", "sold", False, False
    if status == "cancel":
        return "cancel", "canceled_by_client", False, False
    if status == "return":
        return "complete", "sold", False, False
    return "complete", "defect", False, False


def _finance_detail(
    *,
    report_id: int,
    date_from: str,
    date_to: str,
    create_date: str,
    report_type: int,
    rrd_id: int,
    card: dict[str, Any],
    order_dt: str,
    sale_dt: str,
    sale_date: str,
    order_id: int | None,
    srid: str,
    order_uid: str,
    seller_price: float,
    quantity: int,
    is_return: bool,
) -> dict[str, Any]:
    sign = -1.0 if is_return else 1.0
    retail_amount = round(seller_price * 0.9 * sign, 2)
    commission = round(seller_price * 0.15 * sign, 2)
    logistics = round(59.0 * sign, 2)
    storage = round(5.0 * sign, 2)
    acquiring = round(abs(retail_amount) * 0.02, 2) * (1 if not is_return else -1)
    penalty = 0.0
    deduction = 0.0
    for_pay = round(retail_amount - commission - logistics - storage - acquiring - penalty - deduction, 2)
    supplier_name = "WB Home Mock"
    supplier_inn = "7700000001"
    return {
        "reportId": report_id,
        "dateFrom": date_from,
        "dateTo": date_to,
        "createDate": create_date,
        "currency": "RUB",
        "reportType": report_type,
        "rrdId": rrd_id,
        "giId": 1,
        "dlvPrc": 1.0,
        "fixTariffDateFrom": date_from,
        "fixTariffDateTo": date_to,
        "subjectName": card["subject_name"],
        "nmId": card["nm_id"],
        "brandName": card["brand"],
        "vendorCode": card["vendor_code"],
        "title": card["title"],
        "techSize": card["tech_size"],
        "sku": card["barcode"],
        "docTypeName": "Возврат" if is_return else "Продажа",
        "sellerOperName": "Возврат" if is_return else "Продажа",
        "quantity": quantity,
        "retailPrice": _money(seller_price),
        "retailPriceWithDisc": _money(seller_price),
        "retailAmount": _money(retail_amount),
        "salePercent": 0,
        "commissionPercent": 15,
        "officeName": "Склад WB",
        "orderDt": order_dt,
        "saleDt": sale_dt,
        "rrDate": sale_date,
        "shkId": int(card["barcode"]),
        "deliveryAmount": 0 if is_return else 1,
        "returnAmount": 1 if is_return else 0,
        "deliveryService": _money(logistics),
        "giBoxTypeName": "Короб",
        "productDiscountForReport": 20,
        "sellerPromo": 0,
        "spp": 0,
        "kvwBase": 15,
        "kvw": 15,
        "supRatingUp": 0,
        "isKgvpV2": 0,
        "ppvzSalesCommission": _money(commission),
        "forPay": _money(for_pay),
        "ppvzReward": "0",
        "acquiringFee": _money(acquiring),
        "acquiringPercent": 2,
        "paymentProcessing": "Комиссия за организацию платежа с НДС",
        "acquiringBank": "Вайлдберриз Банк",
        "vw": _money(commission),
        "vwNds": _money(commission * 0.2),
        "ppvzOfficeName": "Склад WB",
        "ppvzOfficeId": 15,
        "ppvzSupplierName": supplier_name,
        "ppvzSupplierInn": supplier_inn,
        "declarationNumber": "",
        "stickerId": "",
        "country": "Россия",
        "srvDbs": "0",
        "penalty": _money(penalty),
        "additionalPayment": "0",
        "rebillLogisticCost": "0",
        "paidStorage": _money(storage),
        "deduction": _money(deduction),
        "paidAcceptance": "0",
        "orderId": order_id if order_id is not None else 0,
        "isB2b": False,
        "trbxId": "",
        "installmentCofinancingAmount": "0",
        "wibesDiscountPercent": 0,
        "cashbackAmount": "0",
        "cashbackDiscount": "0",
        "cashbackCommissionChange": "0",
        "paymentSchedule": "0",
        "deliveryMethod": "fbs",
        "sellerPromoId": "",
        "sellerPromoDiscount": "0",
        "loyaltyId": "",
        "loyaltyDiscount": "0",
        "uuidPromocode": "",
        "salePricePromocodeDiscountPrc": "0",
        "articleSubstitution": "",
        "salePriceAffiliatedDiscountPrc": "0",
        "salePriceWholesaleDiscountPrc": "0",
        "b2bCustomerTin": "",
        "paidWithSocialCertificate": False,
        "warehouseLogisticsCoeff": 1,
        "buyerTaxRegistrationReasonCode": "",
        "utdUcdNumber": "",
        "utdUcdDate": "",
        "orderUid": order_uid,
        "srid": srid,
    }


def _report_list_item(
    *,
    report_id: int,
    date_from: str,
    date_to: str,
    create_date: str,
    details: list[dict[str, Any]],
) -> dict[str, Any]:
    retail = sum(float(item["retailAmount"]) for item in details)
    for_pay = sum(float(item["forPay"]) for item in details)
    logistics = sum(float(item["deliveryService"]) for item in details)
    storage = sum(float(item["paidStorage"]) for item in details)
    penalty = sum(float(item["penalty"]) for item in details)
    deduction = sum(float(item["deduction"]) for item in details)
    return {
        "reportId": report_id,
        "sellerFinanceName": "WB Home Mock",
        "dateFrom": date_from,
        "dateTo": date_to,
        "createDate": create_date,
        "currency": "RUB",
        "reportType": 1,
        "retailAmountSum": _money(retail),
        "forPaySum": _money(for_pay),
        "avgSalePercent": 0,
        "deliveryServiceSum": _money(logistics),
        "paidStorageSum": _money(storage),
        "paidAcceptanceSum": "0",
        "deductionSum": _money(deduction),
        "penaltySum": _money(penalty),
        "additionalPaymentSum": "0",
        "cashbackAmountSum": "0",
        "cashbackDiscountSum": "0",
        "cashbackCommissionChangeSum": "0",
        "agencyVatSum": "0",
        "paymentSchedule": "0",
        "bankPaymentSum": _money(for_pay),
    }


def seed_home_activity(conn: Any, store_id: int, now: datetime | None = None) -> None:
    now = now or datetime.now(timezone.utc).replace(microsecond=0)
    if conn.execute("SELECT COUNT(*) FROM order_feed WHERE store_id = ?", (store_id,)).fetchone()[0] > 0:
        return

    cards = []
    for row in conn.execute(
        """
        SELECT c.nm_id, c.vendor_code, c.title, c.brand, c.subject_name, c.sizes,
               p.size_id, p.price, p.discount, p.club_discount
        FROM cards c
        JOIN prices p ON p.store_id = c.store_id AND p.nm_id = c.nm_id
        WHERE c.store_id = ?
        ORDER BY c.nm_id
        """,
        (store_id,),
    ).fetchall():
        sizes = json.loads(row["sizes"] or "[]")
        size = sizes[0] if sizes else {}
        skus = size.get("skus") or []
        cards.append(
            {
                "nm_id": int(row["nm_id"]),
                "vendor_code": row["vendor_code"],
                "article": row["vendor_code"],
                "title": row["title"],
                "brand": row["brand"],
                "subject_name": row["subject_name"],
                "size_id": int(row["size_id"]),
                "tech_size": size.get("techSize") or "",
                "barcode": str(skus[0]) if skus else str(int(row["nm_id"])),
                "price": float(row["price"]),
                "discount": int(row["discount"]),
                "seller_price": round(float(row["price"]) * (1 - int(row["discount"]) / 100), 2),
            }
        )
    if not cards:
        return

    seller_warehouses = conn.execute(
        "SELECT * FROM warehouses WHERE store_id = ? AND kind = 'seller' ORDER BY warehouse_id",
        (store_id,),
    ).fetchall()
    wb_offices = conn.execute(
        "SELECT * FROM warehouses WHERE store_id = ? AND kind = 'wb' ORDER BY warehouse_id",
        (store_id,),
    ).fetchall()
    if not seller_warehouses or not wb_offices:
        return

    rng = random.Random(ACTIVITY_SEED)
    start_date = now.date() - timedelta(days=ACTIVITY_DAYS - 1)
    order_number = 0
    rrd_id = 900000000
    details: list[dict[str, Any]] = []
    claims: list[dict[str, Any]] = []

    for day_index in range(ACTIVITY_DAYS):
        day_date = start_date + timedelta(days=day_index)
        days_ago = (now.date() - day_date).days
        order_count = rng.randint(MIN_ORDERS_PER_DAY, MAX_ORDERS_PER_DAY)
        day_start = datetime.combine(day_date, time.min, tzinfo=timezone.utc)
        for _ in range(order_count):
            order_number += 1
            card = rng.choice(cards)
            is_fbs = rng.random() < 0.7
            status = _status_for_days(days_ago, rng)
            if days_ago == 0:
                max_offset = max(0, int((now - day_start).total_seconds()))
                created = day_start + timedelta(seconds=rng.randint(0, max_offset))
            else:
                created = day_start + timedelta(seconds=rng.randint(0, 86399))

            if status == "created":
                updated = created
            else:
                updated = created + timedelta(days=rng.randint(1, 4), hours=rng.randint(0, 12))
                if updated > now:
                    updated = now - timedelta(minutes=rng.randint(1, 60))
                if updated < created:
                    updated = created
            destination_city, destination_district = rng.choice(DESTINATIONS)
            seller_warehouse = rng.choice(seller_warehouses)
            wb_office = rng.choice(wb_offices)
            order_uid = f"{700000000 + order_number}_{rng.getrandbits(48):012x}"
            srid = f"{7000000000000000000 + order_number}.1.0"
            fbs_order_id = 5000000 + order_number if is_fbs else None
            supplier_status, wb_status, is_cancellable, is_transferable = _supplier_status(status)
            cancel_type = rng.choice(CANCEL_TYPES) if status == "cancel" else None
            created_at = iso(created)
            updated_at = iso(updated)
            seller_price = card["seller_price"]
            price_kopecks = int(round(seller_price * 100))
            destination = f"{destination_city}, тестовая улица, {order_number % 80 + 1}"

            if is_fbs:
                warehouse = seller_warehouse
                warehouse_id = int(warehouse["warehouse_id"])
                office_id = int(warehouse["office_id"])
                warehouse_name = warehouse["name"]
                warehouse_region = warehouse["region_name"] or "Россия"
                is_mp = True
                order_raw = {
                    "address": None,
                    "scanPrice": None,
                    "deliveryType": "fbs",
                    "supplyId": "",
                    "comment": "",
                    "trackNumber": "",
                    "officeId": office_id,
                    "orderUid": order_uid,
                    "article": card["vendor_code"],
                    "colorCode": "",
                    "rid": srid,
                    "createdAt": created_at,
                    "offices": ["Коледино"],
                    "skus": [card["barcode"]],
                    "id": fbs_order_id,
                    "warehouseId": warehouse_id,
                    "nmId": card["nm_id"],
                    "chrtId": card["size_id"],
                    "price": price_kopecks,
                    "convertedPrice": price_kopecks,
                    "currencyCode": 643,
                    "convertedCurrencyCode": 643,
                    "cargoType": 1,
                    "crossBorderType": 0,
                    "isZeroOrder": False,
                    "options": {},
                    "isPickupPointShipmentAllowed": False,
                    "salePrice": price_kopecks,
                    "finalPrice": price_kopecks,
                    "convertedFinalPrice": price_kopecks,
                    "requiredMeta": [],
                    "optionalMeta": [],
                    "ddate": None,
                    "sellerDate": None,
                    "userId": 0,
                }
                conn.execute(
                    """
                    INSERT INTO orders (
                        store_id, order_id, srid, rid, order_uid, nm_id, vendor_code, article,
                        chrt_id, price, converted_price, currency_code, converted_currency_code,
                        status, supplier_status, wb_status, warehouse_id, office_id, cargo_type,
                        cross_border_type, is_zero_order, is_b2b, destination_city,
                        destination_district, is_fbo, raw, created_at, updated_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)
                    """,
                    (
                        store_id,
                        fbs_order_id,
                        srid,
                        srid,
                        order_uid,
                        card["nm_id"],
                        card["vendor_code"],
                        card["article"],
                        card["size_id"],
                        seller_price,
                        seller_price,
                        "643",
                        "643",
                        supplier_status,
                        supplier_status,
                        wb_status,
                        warehouse_id,
                        office_id,
                        1,
                        0,
                        0,
                        0,
                        destination_city,
                        destination_district,
                        _json(order_raw),
                        created_at,
                        updated_at,
                    ),
                )
            else:
                warehouse_id = int(wb_office["warehouse_id"])
                office_id = int(wb_office["office_id"])
                warehouse_name = "Склад WB РФ"
                warehouse_region = "Россия"
                is_mp = False

            feed_raw = {
                "nmId": card["nm_id"],
                "chrtId": card["size_id"],
                "srid": srid,
                "createdAt": created_at,
                "updatedAt": updated_at,
                "status": status,
                "warehouseName": warehouse_name,
                "warehouseRegion": warehouse_region,
                "isMp": is_mp,
                "destinationCity": destination_city,
                "destinationDistrict": destination_district,
                "sellerPrice": seller_price,
                "isB2b": False,
            }
            if cancel_type is not None:
                feed_raw["cancelType"] = cancel_type
            conn.execute(
                """
                INSERT INTO order_feed (
                    store_id, srid, order_uid, nm_id, chrt_id, status, cancel_type, seller_price,
                    warehouse_name, warehouse_region, is_mp, destination_city, destination_district,
                    is_b2b, raw, status_at, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)
                """,
                (
                    store_id,
                    srid,
                    order_uid,
                    card["nm_id"],
                    card["size_id"],
                    status,
                    cancel_type,
                    seller_price,
                    warehouse_name,
                    warehouse_region,
                    1 if is_mp else 0,
                    destination_city,
                    destination_district,
                    _json(feed_raw),
                    updated_at,
                    created_at,
                    updated_at,
                ),
            )

            if status in {"buyout", "return", "returnDefective"}:
                report_date = updated.date()
                day_index_for_report = (report_date - start_date).days
                daily_report_id = 800000 + day_index_for_report
                week_index = day_index_for_report // 7
                weekly_report_id = 810000 + week_index
                week_start = start_date + timedelta(days=week_index * 7)
                week_end = min(now.date(), week_start + timedelta(days=6))
                sale_dt = updated_at
                return_flag = status in {"return", "returnDefective"}
                rrd_id += 1
                raw = _finance_detail(
                    report_id=daily_report_id,
                    date_from=report_date.isoformat(),
                    date_to=report_date.isoformat(),
                    create_date=(report_date + timedelta(days=1)).isoformat(),
                    report_type=1,
                    rrd_id=rrd_id,
                    card=card,
                    order_dt=created_at,
                    sale_dt=sale_dt,
                    sale_date=report_date.isoformat(),
                    order_id=fbs_order_id,
                    srid=srid,
                    order_uid=order_uid,
                    seller_price=seller_price,
                    quantity=1,
                    is_return=return_flag,
                )
                details.append(
                    {
                        "report_date": report_date,
                        "week_index": week_index,
                        "week_start": week_start,
                        "week_end": week_end,
                        "report_id": daily_report_id,
                        "weekly_report_id": weekly_report_id,
                        "raw": raw,
                    }
                )
                if return_flag:
                    claim_id = str(uuid.uuid5(uuid.NAMESPACE_URL, f"wb-claim:{srid}"))
                    claim = {
                        "id": claim_id,
                        "user_comment": "Не подошёл товар, прошу вернуть средства.",
                        "dt": updated_at,
                        "imt_name": card["title"],
                        "nm_id": card["nm_id"],
                        "status": 2,
                        "status_ex": 8,
                        "price": seller_price,
                        "currency_code": "643",
                        "video_paths": [],
                        "photos": [],
                        "srid": srid,
                        "is_archive": (now.date() - report_date).days > 14,
                    }
                    claim_raw = dict(claim)
                    claim_raw["is_archive"] = bool(claim_raw["is_archive"])
                    claims.append(
                        {
                            "claim_id": claim_id,
                            "nm_id": card["nm_id"],
                            "srid": srid,
                            "status": "2",
                            "status_ex": 8,
                            "dt": updated_at,
                            "created_date": updated_at,
                            "reason": "Не подошёл товар",
                            "user_comment": claim["user_comment"],
                            "price": seller_price,
                            "currency_code": "643",
                            "is_archive": 1 if claim["is_archive"] else 0,
                            "raw": claim_raw,
                        }
                    )

    if not details:
        conn.commit()
        return

    daily_groups: dict[date, list[dict[str, Any]]] = {}
    weekly_groups: dict[int, list[dict[str, Any]]] = {}
    for detail in details:
        daily_groups.setdefault(detail["report_date"], []).append(detail)
        weekly_groups.setdefault(detail["week_index"], []).append(detail)

    for report_date, items in sorted(daily_groups.items()):
        report_id = int(items[0]["report_id"])
        date_text = report_date.isoformat()
        list_item = _report_list_item(
            report_id=report_id,
            date_from=date_text,
            date_to=date_text,
            create_date=(report_date + timedelta(days=1)).isoformat(),
            details=[item["raw"] for item in items],
        )
        conn.execute(
            """
            INSERT INTO finance_reports (
                store_id, report_id, date_from, date_to, create_date, currency, period,
                report_type, seller_finance_name, totals, raw
            ) VALUES (?, ?, ?, ?, ?, 'RUB', 'daily', 1, ?, ?, ?)
            """,
            (
                store_id,
                report_id,
                date_text,
                date_text,
                (report_date + timedelta(days=1)).isoformat(),
                "WB Home Mock",
                _json(list_item),
                _json(list_item),
            ),
        )
        for item in items:
            raw = item["raw"]
            conn.execute(
                """
                INSERT INTO finance_details (
                    store_id, report_id, rrd_id, srid, order_uid, nm_id, sale_date, sale_dt,
                    order_dt, document_type, retail_amount, for_pay, commission, logistics,
                    storage, penalty, acquiring, currency, raw
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'RUB', ?)
                """,
                (
                    store_id,
                    report_id,
                    int(raw["rrdId"]),
                    raw["srid"],
                    raw["orderUid"],
                    raw["nmId"],
                    raw["rrDate"],
                    raw["saleDt"],
                    raw["orderDt"],
                    raw["docTypeName"],
                    float(raw["retailAmount"]),
                    float(raw["forPay"]),
                    float(raw["ppvzSalesCommission"]),
                    float(raw["deliveryService"]),
                    float(raw["paidStorage"]),
                    float(raw["penalty"]),
                    float(raw["acquiringFee"]),
                    _json(raw),
                ),
            )

    for week_index, items in sorted(weekly_groups.items()):
        week_start = items[0]["week_start"]
        week_end = items[0]["week_end"]
        weekly_report_id = int(items[0]["weekly_report_id"])
        date_from = week_start.isoformat()
        date_to = week_end.isoformat()
        create_date = (week_end + timedelta(days=1)).isoformat()
        list_item = _report_list_item(
            report_id=weekly_report_id,
            date_from=date_from,
            date_to=date_to,
            create_date=create_date,
            details=[item["raw"] for item in items],
        )
        conn.execute(
            """
            INSERT INTO finance_reports (
                store_id, report_id, date_from, date_to, create_date, currency, period,
                report_type, seller_finance_name, totals, raw
            ) VALUES (?, ?, ?, ?, ?, 'RUB', 'weekly', 1, ?, ?, ?)
            """,
            (
                store_id,
                weekly_report_id,
                date_from,
                date_to,
                create_date,
                "WB Home Mock",
                _json(list_item),
                _json(list_item),
            ),
        )
        for item in items:
            raw = dict(item["raw"])
            raw["reportId"] = weekly_report_id
            raw["dateFrom"] = date_from
            raw["dateTo"] = date_to
            raw["createDate"] = create_date
            rrd_id += 1
            raw["rrdId"] = rrd_id
            conn.execute(
                """
                INSERT INTO finance_details (
                    store_id, report_id, rrd_id, srid, order_uid, nm_id, sale_date, sale_dt,
                    order_dt, document_type, retail_amount, for_pay, commission, logistics,
                    storage, penalty, acquiring, currency, raw
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'RUB', ?)
                """,
                (
                    store_id,
                    weekly_report_id,
                    rrd_id,
                    raw["srid"],
                    raw["orderUid"],
                    raw["nmId"],
                    raw["rrDate"],
                    raw["saleDt"],
                    raw["orderDt"],
                    raw["docTypeName"],
                    float(raw["retailAmount"]),
                    float(raw["forPay"]),
                    float(raw["ppvzSalesCommission"]),
                    float(raw["deliveryService"]),
                    float(raw["paidStorage"]),
                    float(raw["penalty"]),
                    float(raw["acquiringFee"]),
                    _json(raw),
                ),
            )

    for claim in claims:
        conn.execute(
            """
            INSERT INTO return_claims (
                store_id, claim_id, nm_id, srid, status, status_ex, dt, created_date,
                reason, user_comment, price, currency_code, is_archive, raw
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            """,
            (
                store_id,
                claim["claim_id"],
                claim["nm_id"],
                claim["srid"],
                claim["status"],
                claim["status_ex"],
                claim["dt"],
                claim["created_date"],
                claim["reason"],
                claim["user_comment"],
                claim["price"],
                claim["currency_code"],
                claim["is_archive"],
                _json(claim["raw"]),
            ),
        )

    for_pay_sum = sum(float(item["raw"]["forPay"]) for item in details)
    current = round(for_pay_sum * 0.75, 2)
    for_withdraw = round(for_pay_sum * 0.4, 2)
    conn.execute(
        """
        INSERT INTO finance_balance (store_id, currency, current, for_withdraw, updated_at)
        VALUES (?, 'RUB', ?, ?, ?)
        ON CONFLICT(store_id) DO UPDATE SET
            currency = excluded.currency,
            current = excluded.current,
            for_withdraw = excluded.for_withdraw,
            updated_at = excluded.updated_at
        """,
        (store_id, current, for_withdraw, iso(now)),
    )
    conn.commit()
