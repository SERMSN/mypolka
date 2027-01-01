from __future__ import annotations

import json
import random
import uuid
from datetime import date, datetime, time, timedelta, timezone
from typing import Any

ENGAGEMENT_SEED = 20270105
ENGAGEMENT_DAYS = 30
FEEDBACKS_PER_CARD = 2

CAMPAIGN_SPECS = [
    {
        "advert_id": 1234501,
        "name": "Поиск — новинки",
        "type": 9,
        "status": 9,
        "payment_type": "cpc",
        "placements": ["search"],
        "budget": 120000,
        "daily_budget": 5000,
        "ended": False,
        "card_offset": 0,
        "card_count": 12,
    },
    {
        "advert_id": 1234502,
        "name": "Рекомендации — хиты",
        "type": 9,
        "status": 9,
        "payment_type": "cpm",
        "placements": ["recommendations"],
        "budget": 90000,
        "daily_budget": 4000,
        "ended": False,
        "card_offset": 12,
        "card_count": 12,
    },
    {
        "advert_id": 1234503,
        "name": "Комбинированная — распродажа",
        "type": 9,
        "status": 11,
        "payment_type": "cpc",
        "placements": ["combined"],
        "budget": 60000,
        "daily_budget": 3000,
        "ended": False,
        "card_offset": 24,
        "card_count": 10,
    },
    {
        "advert_id": 1234504,
        "name": "Авто — бренд",
        "type": 8,
        "status": 7,
        "payment_type": "cpm",
        "placements": ["combined"],
        "budget": 40000,
        "daily_budget": 2000,
        "ended": True,
        "card_offset": 34,
        "card_count": 8,
    },
]

FEEDBACK_TEXTS = [
    (5, "Отличный товар, всё понравилось", "Качество", "Нет"),
    (5, "Спасибо, всё подошло", "Цена", "Нет"),
    (4, "Хороший товар, но упаковка помята", "Цена", "Упаковка"),
    (4, "Нормально, ожидал чуть лучшего качества", "Внешний вид", "Качество"),
    (3, "Ожидал большего", "Цена", "Качество"),
    (2, "Не подошёл размер", "Цена", "Размер"),
    (1, "Брак, разочарован", "Нет", "Качество"),
]

FEEDBACK_WEIGHTS = [40, 30, 20, 10, 6, 3, 1]

CUSTOMERS = ["Анна", "Иван", "Мария", "Дмитрий", "Елена", "Сергей", "Ольга", "Алексей"]

ANSWER_TEXTS = [
    "Спасибо за отзыв! Ждём вас снова.",
    "Благодарим за обратную связь, передали информацию команде.",
    "Спасибо, что выбрали наш магазин!",
]


def iso(value: datetime) -> str:
    return value.astimezone(timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z")


def _json(value: Any) -> str:
    return json.dumps(value, ensure_ascii=False, separators=(",", ":"))


def _int_id(value: str) -> int:
    return int(uuid.uuid5(uuid.NAMESPACE_URL, value).hex[:12], 16)


def _feedback_id(nm_id: int, index: int) -> str:
    digest = uuid.uuid5(uuid.NAMESPACE_URL, f"wb-feedback:{nm_id}:{index}").hex
    return digest[:21]


def _date_range(now: datetime) -> list[date]:
    end = now.date()
    return [end - timedelta(days=ENGAGEMENT_DAYS - 1 - index) for index in range(ENGAGEMENT_DAYS)]


def _campaign_cards(cards: list[dict[str, Any]], spec: dict[str, Any]) -> list[dict[str, Any]]:
    start = spec["card_offset"]
    return cards[start : start + spec["card_count"]]


def seed_home_engagement(conn: Any, store_id: int, now: datetime | None = None) -> None:
    now = now or datetime.now(timezone.utc).replace(microsecond=0)
    if conn.execute("SELECT COUNT(*) FROM feedbacks WHERE store_id = ?", (store_id,)).fetchone()[0] > 0:
        return

    cards = []
    for row in conn.execute(
        """
        SELECT c.nm_id, c.imt_id, c.vendor_code, c.title, c.brand, c.subject_id,
               c.subject_name, c.sizes, c.tags, c.created_at, p.price, p.discount
        FROM cards c
        JOIN prices p ON p.store_id = c.store_id AND p.nm_id = c.nm_id
        WHERE c.store_id = ?
        ORDER BY c.nm_id
        """,
        (store_id,),
    ).fetchall():
        sizes = json.loads(row["sizes"] or "[]")
        size = sizes[0] if sizes else {}
        cards.append(
            {
                "nm_id": int(row["nm_id"]),
                "imt_id": int(row["imt_id"] or row["nm_id"]),
                "vendor_code": row["vendor_code"],
                "title": row["title"],
                "brand": row["brand"],
                "subject_id": int(row["subject_id"] or 0),
                "subject_name": row["subject_name"],
                "size": size.get("techSize") or "",
                "barcode": (size.get("skus") or [""])[0],
                "created_at": row["created_at"],
                "price": float(row["price"]),
                "discount": int(row["discount"]),
            }
        )
    if not cards:
        return

    rng = random.Random(ENGAGEMENT_SEED)
    days = _date_range(now)
    start_date = days[0]

    # Campaigns and their V3 payloads.
    for spec in CAMPAIGN_SPECS:
        campaign_cards = _campaign_cards(cards, spec)
        created = start_date - timedelta(days=rng.randint(2, 10))
        started = created + timedelta(hours=1)
        ended = now - timedelta(days=2) if spec["ended"] else None
        placements = spec["placements"]
        timestamps = {
            "created": iso(datetime.combine(created, time(hour=10), tzinfo=timezone.utc)),
            "updated": iso(now - timedelta(days=1)),
            "started": iso(datetime.combine(started, time(hour=11), tzinfo=timezone.utc)),
            "ended": iso(ended) if ended else None,
        }
        nms = []
        for card in campaign_cards:
            bid_type = "combined" if placements == ["combined"] else placements[0]
            nms.append(
                {
                    "nmId": card["nm_id"],
                    "subject": {"id": card["subject_id"], "name": card["subject_name"]},
                    "bids": [{"type": bid_type, "value": 15000}],
                }
            )
        raw = {
            "advertId": spec["advert_id"],
            "status": spec["status"],
            "settings": {
                "paymentType": spec["payment_type"],
                "name": spec["name"],
                "placements": placements,
            },
            "nms": nms,
            "timestamps": timestamps,
            "currency": "RUB",
            "restrictions": {"canChangeNms": True},
        }
        conn.execute(
            """
            INSERT INTO campaigns (
                store_id, advert_id, name, type, status, payment_type, budget,
                daily_budget, start_date, end_date, raw
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            """,
            (
                store_id,
                spec["advert_id"],
                spec["name"],
                str(spec["type"]),
                str(spec["status"]),
                spec["payment_type"],
                float(spec["budget"]),
                float(spec["daily_budget"]),
                timestamps["started"],
                timestamps["ended"],
                _json(raw),
            ),
        )

    # Flat campaign statistics and daily spend.
    for spec in CAMPAIGN_SPECS:
        campaign_cards = _campaign_cards(cards, spec)
        selected = campaign_cards[:3]
        placements = ["search", "recommendation"] if spec["placements"] == ["combined"] else [
            "search" if spec["placements"][0] == "search" else "recommendation"
        ]
        for day in days:
            for card in selected:
                for placement in placements:
                    conversion_types = ["direct", "multicard" if (day.day + card["nm_id"]) % 2 == 0 else "associated"]
                    for conversion in conversion_types:
                        if conversion == "direct":
                            views = rng.randint(800, 2600)
                            clicks = rng.randint(18, 90)
                            spend = round(clicks * rng.uniform(9.0, 28.0), 2)
                            orders = rng.randint(1, 5)
                            revenue = round(orders * card["price"] * rng.uniform(0.75, 0.95), 2)
                            atbs = max(1, clicks // rng.randint(4, 8))
                            shks = orders
                            canceled = 0
                            avg_pos = round(rng.uniform(8, 45), 1)
                        else:
                            views = rng.randint(100, 600)
                            clicks = 0
                            spend = 0.0
                            orders = rng.randint(0, 2)
                            revenue = round(orders * card["price"] * rng.uniform(0.7, 0.9), 2) if orders else 0.0
                            atbs = 0
                            shks = orders
                            canceled = 0
                            avg_pos = None
                        ctr = round(clicks / views * 100, 2) if views else 0.0
                        cpc = round(spend / clicks, 2) if clicks else 0.0
                        cr = round(orders / clicks, 4) if clicks else 0.0
                        row = {
                            "advertId": spec["advert_id"],
                            "nmId": card["nm_id"],
                            "date": day.isoformat(),
                            "placement": placement,
                            "conversionType": conversion,
                            "currency": "RUB",
                            "views": views,
                            "clicks": clicks,
                            "ctr": ctr,
                            "cpc": cpc,
                            "sum": spend,
                            "atbs": atbs,
                            "orders": orders,
                            "cr": cr,
                            "shks": shks,
                            "sumPrice": revenue,
                            "canceled": canceled,
                        }
                        if placement == "search" and conversion == "direct":
                            row["avgPos"] = avg_pos
                        conn.execute(
                            """
                            INSERT INTO ad_stats (
                                store_id, advert_id, dt, nm_id, placement, conversion_type,
                                views, clicks, spend, orders, revenue, raw
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            """,
                            (
                                store_id,
                                spec["advert_id"],
                                day.isoformat(),
                                card["nm_id"],
                                placement,
                                conversion,
                                views,
                                clicks,
                                spend,
                                orders,
                                revenue,
                                _json(row),
                            ),
                        )

    # Seller balance, campaign budgets and feedbacks.
    cashbacks = [
        {
            "sum": 5000,
            "percent": 10,
            "expiration_date": iso(now + timedelta(days=45)),
        }
    ]
    balance_raw = {
        "balance": 350000,
        "net": 0,
        "currency": "RUB",
        "bonus": 20000,
        "cashbacks": cashbacks,
    }
    conn.execute(
        """
        INSERT INTO promotion_balances (
            store_id, balance, net, currency, bonus, cashbacks, raw
        ) VALUES (?, 350000, 0, 'RUB', 20000, ?, ?)
        """,
        (store_id, _json(cashbacks), _json(balance_raw)),
    )

    all_feedbacks: list[dict[str, Any]] = []
    for card in cards:
        for index in range(FEEDBACKS_PER_CARD):
            valuation, text, pros, cons = rng.choices(
                FEEDBACK_TEXTS, weights=FEEDBACK_WEIGHTS, k=1
            )[0]
            day = rng.choice(days)
            created = datetime.combine(
                day,
                time(hour=rng.randint(8, 22), minute=rng.randint(0, 59)),
                tzinfo=timezone.utc,
            )
            if created > now:
                created = now - timedelta(minutes=rng.randint(1, 120))
            feedback_id = _feedback_id(card["nm_id"], index)
            answered = rng.random() < 0.7
            answer_text = rng.choice(ANSWER_TEXTS) if answered else None
            answer = (
                {"text": answer_text, "state": "wbRu", "editable": False}
                if answer_text
                else None
            )
            feedback = {
                "id": feedback_id,
                "text": text,
                "pros": pros,
                "cons": cons,
                "productValuation": valuation,
                "createdDate": iso(created),
                "answer": answer,
                "state": "wbRu",
                "productDetails": {
                    "imtId": card["imt_id"],
                    "nmId": card["nm_id"],
                    "productName": card["title"],
                    "supplierArticle": card["vendor_code"],
                    "supplierName": "WB Home Mock",
                    "brandName": card["brand"],
                    "size": card["size"],
                },
                "orderStatus": "sold",
                "video": {"previewImage": "", "link": "", "durationSec": 0},
                "wasViewed": True,
                "photoLinks": [],
                "userName": rng.choice(CUSTOMERS),
                "matchingSize": "ok",
                "isAbleSupplierFeedbackValuation": False,
                "supplierFeedbackValuation": valuation,
                "isAbleSupplierProductValuation": False,
                "supplierProductValuation": valuation,
                "isAbleReturnProductOrders": False,
                "returnProductOrdersDate": None,
                "bables": [],
                "lastOrderShkId": 0,
                "lastOrderCreatedAt": None,
                "color": "",
                "subjectId": card["subject_id"],
                "subjectName": card["subject_name"],
                "parentFeedbackId": None,
                "childFeedbackId": None,
            }
            conn.execute(
                """
                INSERT INTO feedbacks (
                    store_id, feedback_id, nm_id, product_valuation, text, created_date,
                    is_answered, answer, photos, video, order_status, raw
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, '[]', ?, 'sold', ?)
                """,
                (
                    store_id,
                    feedback_id,
                    card["nm_id"],
                    valuation,
                    text,
                    iso(created),
                    1 if answered else 0,
                    answer_text or "",
                    _json({"previewImage": "", "link": "", "durationSec": 0}),
                    _json(feedback),
                ),
            )
            all_feedbacks.append(
                {
                    "nm_id": card["nm_id"],
                    "valuation": valuation,
                    "answered": answered,
                }
            )

    by_card: dict[int, list[dict[str, Any]]] = {}
    for feedback in all_feedbacks:
        by_card.setdefault(feedback["nm_id"], []).append(feedback)

    total_valuation = sum(item["valuation"] for item in all_feedbacks)
    seller_rating = round(total_valuation / len(all_feedbacks), 2) if all_feedbacks else 0.0
    star_totals = {star: 0 for star in range(1, 6)}
    for item in all_feedbacks:
        star_totals[int(item["valuation"])] += 1
    seller_feedback_increase = {
        "current": len(all_feedbacks),
        "total": len(all_feedbacks),
        "dynamics": 0,
        "fiveStar": {"current": star_totals[5], "total": star_totals[5], "dynamics": 0},
        "fourStar": {"current": star_totals[4], "total": star_totals[4], "dynamics": 0},
        "threeStar": {"current": star_totals[3], "total": star_totals[3], "dynamics": 0},
        "twoStar": {"current": star_totals[2], "total": star_totals[2], "dynamics": 0},
        "oneStar": {"current": star_totals[1], "total": star_totals[1], "dynamics": 0},
    }
    conn.execute(
        """
        INSERT INTO seller_ratings (store_id, rating, feedback_count, raw)
        VALUES (?, ?, ?, ?)
        """,
        (
            store_id,
            seller_rating,
            len(all_feedbacks),
            _json(
                {
                    "sellerRating": {"current": seller_rating, "dynamics": 0},
                    "feedbackIncrease": seller_feedback_increase,
                }
            ),
        ),
    )

    for card in cards:
        feedbacks = by_card.get(card["nm_id"], [])
        ratings = [item["valuation"] for item in feedbacks]
        count = len(feedbacks)
        average = round(sum(ratings) / count, 2) if count else 0.0
        stars = {star: sum(1 for rating in ratings if rating == star) for star in range(1, 6)}
        item_raw = {
            "nmId": card["nm_id"],
            "title": card["title"],
            "vendorCode": card["vendor_code"],
            "subjectId": card["subject_id"],
            "subjectName": card["subject_name"],
            "brandName": card["brand"],
            "pinnedFeedback": False,
            "rating": round(8.2 + rng.random() * 1.7, 2),
            "feedbackRating": {"current": average, "dynamics": 0, "percentile": round(rng.uniform(0, 10), 1)},
            "feedbackCount": {"current": count, "dynamics": 0},
            "fiveStar": {"current": stars[5], "dynamics": 0},
            "fourStar": {"current": stars[4], "dynamics": 0},
            "threeStar": {"current": stars[3], "dynamics": 0},
            "twoStar": {"current": stars[2], "dynamics": 0},
            "oneStar": {"current": stars[1], "dynamics": 0},
            "disqualified": 0,
            "isShadowed": False,
        }
        conn.execute(
            """
            INSERT INTO item_ratings (
                store_id, nm_id, rating, feedback_rating, feedback_count, hidden, raw
            ) VALUES (?, ?, ?, ?, ?, 0, ?)
            """,
            (
                store_id,
                card["nm_id"],
                item_raw["rating"],
                average,
                count,
                _json(item_raw),
            ),
        )

    conn.commit()
