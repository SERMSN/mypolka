from __future__ import annotations

import json
import random
import sqlite3
from datetime import datetime, timedelta, timezone
from pathlib import Path
from typing import Any

DEFAULT_DB_PATH = Path(__file__).resolve().parent / "data" / "ozon.sqlite"

CLIENT_ID = "1000001"
API_KEY = "mock-ozon-api-key"
PERFORMANCE_CLIENT_ID = "mock-performance@advertising.performance.ozon.ru"
PERFORMANCE_CLIENT_SECRET = "mock-performance-secret"
CURRENCY = "RUB"
SEED = 20261221
AUTO_SEED = 20261001
HOUSEHOLD_SEED = 20261225

CATEGORY_ROWS = [
    (17028922, "Электроника", 91565, "Наушники и колонки"),
    (17028923, "Дом", 91566, "Кухня и декор"),
    (17028924, "Одежда", 91567, "Худи и футболки"),
    (17028925, "Красота", 91568, "Уход за кожей"),
    (17028926, "Спорт", 91569, "Йога и фитнес"),
    (17028927, "Аксессуары", 91570, "Рюкзаки и сумки"),
]

ATTRIBUTE_ROWS = [
    (85, "Бренд", True, 0),
    (9048, "Название", True, 0),
    (4191, "Описание", False, 0),
    (10096, "Цвет", False, 0),
    (4385, "Гарантийный срок", False, 0),
    (4389, "Страна-изготовитель", False, 0),
    (5076, "Производитель", False, 0),
]

WAREHOUSE_ROWS = [
    (
        101,
        "Хоругвино",
        "Хоругвино (FBO)",
        "fbo",
        1,
        "Москва",
        "Московская область, г. Химки, Хоругвино",
        "Europe/Moscow",
        1,
        1,
        "FULL_FILLMENT",
    ),
    (
        102,
        "Санкт-Петербург",
        "СПб (FBO)",
        "fbo",
        2,
        "Санкт-Петербург",
        "Санкт-Петербург, Шушары",
        "Europe/Moscow",
        1,
        1,
        "FULL_FILLMENT",
    ),
    (
        201,
        "Склад продавца",
        "Склад продавца (FBS)",
        "fbs",
        1,
        "Москва",
        "Москва, Склад продавца",
        "Europe/Moscow",
        1,
        1,
        "FBS",
    ),
]

BASE_PRODUCT_SEEDS = [
    {
        "product_id": 100001,
        "sku": 500001,
        "offer_id": "AUD-PRO",
        "name": "Wireless Earbuds Pro",
        "category_id": 17028922,
        "brand": "SoundLine",
        "price": 5490.0,
        "old_price": 6990.0,
        "net_price": 2700.0,
        "photos": 4,
        "video": True,
        "rating": 88.0,
        "color": "Чёрный",
        "description": "Беспроводные наушники с активным шумоподавлением, Bluetooth 5.3 и зарядным кейсом до 30 часов работы. Подходят для музыки, звонков и спорта.",
        "stock": {"fbo": {101: (18, 3), 102: (7, 1)}, "fbs": {201: (32, 4)}},
        "in_transit": 6,
    },
    {
        "product_id": 100002,
        "sku": 500002,
        "offer_id": "BAG-20L",
        "name": "Everyday Backpack 20L",
        "category_id": 17028927,
        "brand": "Trailhead",
        "price": 3890.0,
        "old_price": 4790.0,
        "net_price": 1850.0,
        "photos": 3,
        "video": False,
        "rating": 84.0,
        "color": "Серый",
        "description": "Городской рюкзак объёмом 20 литров с отделением для ноутбука 15.6 дюйма, водоотталкивающей тканью и удобными лямками. Подходит для работы и коротких поездок.",
        "stock": {"fbo": {101: (10, 2)}, "fbs": {201: (24, 2)}},
        "in_transit": 4,
    },
    {
        "product_id": 100003,
        "sku": 500003,
        "offer_id": "SKN-SET",
        "name": "Skincare Set",
        "category_id": 17028925,
        "brand": "Aurora Care",
        "price": 2790.0,
        "old_price": 3490.0,
        "net_price": 1180.0,
        "photos": 2,
        "video": False,
        "rating": 79.0,
        "color": "Белый",
        "description": "Набор для ухода за кожей из сыворотки, крема и очищающего средства. Подходит для ежедневного использования и нормальной кожи.",
        "stock": {"fbo": {101: (14, 1), 102: (3, 0)}, "fbs": {201: (16, 1)}},
        "in_transit": 2,
    },
    {
        "product_id": 100004,
        "sku": 500004,
        "offer_id": "HDY-001",
        "name": "Cotton Hoodie",
        "category_id": 17028924,
        "brand": "Northwear",
        "price": 4290.0,
        "old_price": 5490.0,
        "net_price": 2050.0,
        "photos": 1,
        "video": False,
        "rating": 72.0,
        "color": "Тёмно-синий",
        "description": "Худи из плотного хлопка с капюшоном, мягкой подкладкой и карманом-кенгуру. Универсальная модель для повседневной носки.",
        "stock": {"fbo": {102: (6, 1)}, "fbs": {201: (12, 0)}},
        "in_transit": 0,
    },
    {
        "product_id": 100005,
        "sku": 500005,
        "offer_id": "KSC-001",
        "name": "Kitchen Scale",
        "category_id": 17028923,
        "brand": "Lumio",
        "price": 1990.0,
        "old_price": 2490.0,
        "net_price": 890.0,
        "photos": 2,
        "video": True,
        "rating": 83.0,
        "color": "Белый",
        "description": "Кухонные весы с точностью до 1 грамма, дисплеем и функцией тарирования. Максимальная нагрузка 5 килограммов.",
        "stock": {"fbo": {101: (22, 2)}, "fbs": {201: (40, 3)}},
        "in_transit": 5,
    },
    {
        "product_id": 100006,
        "sku": 500006,
        "offer_id": "TMG-450",
        "name": "Travel Mug 450 ml",
        "category_id": 17028923,
        "brand": "Nordic Home",
        "price": 1490.0,
        "old_price": 1890.0,
        "net_price": 620.0,
        "photos": 3,
        "video": False,
        "rating": 90.0,
        "color": "Графит",
        "description": "Термокружка объёмом 450 миллилитров с двойными стенками и герметичной крышкой. Долго сохраняет температуру напитка в дороге и офисе.",
        "stock": {"fbo": {101: (26, 2)}, "fbs": {201: (28, 1)}},
        "in_transit": 3,
    },
    {
        "product_id": 100007,
        "sku": 500007,
        "offer_id": "LMP-101",
        "name": "Desk Lamp",
        "category_id": 17028923,
        "brand": "Nordic Home",
        "price": 3290.0,
        "old_price": 3990.0,
        "net_price": 1450.0,
        "photos": 3,
        "video": False,
        "rating": 74.0,
        "color": "Чёрный",
        "description": "Настольная светодиодная лампа с регулировкой яркости и угла наклона. Подходит для рабочего стола и чтения.",
        "stock": {"fbo": {101: (8, 0)}, "fbs": {201: (10, 1)}},
        "in_transit": 0,
    },
    {
        "product_id": 100008,
        "sku": 500008,
        "offer_id": "YGA-MAT",
        "name": "Yoga Mat",
        "category_id": 17028926,
        "brand": "FlowFit",
        "price": 2590.0,
        "old_price": 3190.0,
        "net_price": 1100.0,
        "photos": 2,
        "video": False,
        "rating": 66.0,
        "color": "Фиолетовый",
        "description": "Коврик для йоги с нескользящим покрытием и толщиной 6 миллиметров. Подходит для занятий дома и в зале.",
        "stock": {"fbo": {102: (4, 0)}, "fbs": {201: (8, 0)}},
        "in_transit": 0,
    },
    {
        "product_id": 100009,
        "sku": 500009,
        "offer_id": "MUG-350",
        "name": "Ceramic Mug 350 ml",
        "category_id": 17028923,
        "brand": "Nordic Home",
        "price": 990.0,
        "old_price": 1290.0,
        "net_price": 390.0,
        "photos": 1,
        "video": False,
        "rating": 81.0,
        "color": "Белый",
        "description": "Керамическая кружка объёмом 350 миллилитров. Подходит для чая, кофе и какао.",
        "stock": {"fbo": {101: (5, 0)}, "fbs": {201: (0, 0)}},
        "in_transit": 0,
    },
    {
        "product_id": 100010,
        "sku": 500010,
        "offer_id": "PHN-CSE",
        "name": "Phone Case",
        "category_id": 17028927,
        "brand": None,
        "price": 1290.0,
        "old_price": 1590.0,
        "net_price": 410.0,
        "photos": 0,
        "video": False,
        "rating": 55.0,
        "color": "Прозрачный",
        "description": "",
        "stock": {"fbo": {101: (1, 0)}, "fbs": {201: (3, 0)}},
        "in_transit": 0,
    },
]


def _build_product_seeds() -> list[dict[str, Any]]:
    rng = random.Random(SEED)
    variants = ["Classic", "Plus", "Mini", "Max", "Studio", "Travel", "Eco", "Smart", "Edition"]
    colors = ["Чёрный", "Белый", "Серый", "Синий", "Зелёный", "Бежевый", "Красный", "Жёлтый", "Фиолетовый"]
    seeds = [dict(product) for product in BASE_PRODUCT_SEEDS]

    for offset in range(90):
        index = offset + 1
        base = BASE_PRODUCT_SEEDS[(index - 1) % len(BASE_PRODUCT_SEEDS)]
        product_number = 10 + index
        variant = variants[((index - 1) // len(BASE_PRODUCT_SEEDS)) % len(variants)]
        price = round(base["price"] * (0.82 + ((index * 17) % 45) / 100), 2)
        stock = {
            "fbo": {},
            "fbs": {201: (rng.randint(0, 35), rng.randint(0, 3))},
        }
        if rng.random() < 0.82:
            stock["fbo"][101] = (rng.randint(0, 24), rng.randint(0, 3))
        if rng.random() < 0.42:
            stock["fbo"][102] = (rng.randint(0, 12), rng.randint(0, 2))
        if not stock["fbo"]:
            stock["fbo"][101] = (0, 0)

        seeds.append({
            "product_id": 100000 + product_number,
            "sku": 500000 + product_number,
            "offer_id": f"{base['offer_id']}-{product_number:03d}",
            "name": f"{base['name']} · {variant}",
            "category_id": base["category_id"],
            "brand": base["brand"],
            "price": price,
            "old_price": round(price * 1.28, 2),
            "net_price": round(price * 0.48, 2),
            "photos": 0 if index % 17 == 0 else rng.randint(2, 5),
            "video": rng.random() < 0.35,
            "rating": round(rng.uniform(55.0, 94.0), 1),
            "color": colors[(index - 1) % len(colors)],
            "description": "" if index % 19 == 0 else f"{base['description']} Вариант: {variant}.",
            "stock": stock,
            "in_transit": rng.randint(0, 5),
        })

    return seeds


PRODUCT_SEEDS = _build_product_seeds()

AUTO_CATEGORY_ROWS = [
    (27028921, "Авто", 92501, "Автоаксессуары"),
    (27028922, "Авто", 92502, "Масла и жидкости"),
    (27028923, "Авто", 92503, "Автоэлектроника"),
    (27028924, "Авто", 92504, "Шины и диски"),
]

HOUSEHOLD_CATEGORY_ROWS = [
    (28028921, "Уборка", 93501, "Хозтовары для уборки"),
    (28028922, "Стирка", 93502, "Средства для стирки"),
    (28028923, "Кухня", 93503, "Кухонные принадлежности"),
    (28028924, "Ванная", 93504, "Аксессуары для ванной"),
    (28028925, "Хранение", 93505, "Организация хранения"),
]

HOUSEHOLD_PRODUCT_BASES = [
    {
        "offer_id": "HH-FLOOR-CLEANER",
        "name": "Средство для мытья полов",
        "category_id": 28028921,
        "brand": "CleanHome",
        "price": 690.0,
        "color": "Голубой",
        "description": "Концентрированное средство для мытья полов и твёрдых поверхностей с нейтральным ароматом.",
        "variants": [("1 л", 0.7), ("2 л", 1.0), ("5 л", 1.8), ("10 л", 2.9), ("20 л", 4.8)],
    },
    {
        "offer_id": "HH-TOILET-GEL",
        "name": "Гель для унитаза",
        "category_id": 28028921,
        "brand": "CleanHome",
        "price": 590.0,
        "color": "Синий",
        "description": "Гель для удаления известкового налёта и стойкого запаха в санузле.",
        "variants": [("1 шт", 0.8), ("2 шт", 1.0), ("3 шт", 1.3), ("5 шт", 1.9), ("10 шт", 3.4)],
    },
    {
        "offer_id": "HH-MICROFIBER",
        "name": "Салфетки из микрофибры",
        "category_id": 28028921,
        "brand": "CleanHome",
        "price": 490.0,
        "color": "Салатовый",
        "description": "Мягкие многоразовые салфетки для сухой и влажной уборки без разводов.",
        "variants": [("3 шт", 0.8), ("5 шт", 1.0), ("10 шт", 1.5), ("20 шт", 2.4), ("50 шт", 4.8)],
    },
    {
        "offer_id": "HH-MOP-BUCKET",
        "name": "Швабра с ведром",
        "category_id": 28028921,
        "brand": "HomeEase",
        "price": 1990.0,
        "color": "Серый",
        "description": "Комплект швабры с ведром и отжимом для эффективной уборки пола.",
        "variants": [("8 л", 0.85), ("10 л", 1.0), ("12 л", 1.15), ("15 л", 1.35), ("20 л", 1.6)],
    },
    {
        "offer_id": "HH-BROOM-SET",
        "name": "Веник и совок",
        "category_id": 28028921,
        "brand": "HomeEase",
        "price": 990.0,
        "color": "Бежевый",
        "description": "Набор для сухой уборки с длинной ручкой и удобным совком.",
        "variants": [("1 набор", 0.9), ("2 набора", 1.0), ("3 набора", 1.25), ("5 наборов", 1.8), ("10 наборов", 3.2)],
    },
    {
        "offer_id": "HH-LAUNDRY-GEL",
        "name": "Гель для стирки",
        "category_id": 28028922,
        "brand": "FreshWash",
        "price": 890.0,
        "color": "Зелёный",
        "description": "Жидкий гель для стирки цветных и белых тканей, хорошо выполаскивается.",
        "variants": [("0.5 л", 0.65), ("1 л", 1.0), ("2 л", 1.75), ("5 л", 3.9), ("10 л", 7.2)],
    },
    {
        "offer_id": "HH-LAUNDRY-SOAP",
        "name": "Хозяйственное мыло",
        "category_id": 28028922,
        "brand": "FreshWash",
        "price": 190.0,
        "color": "Коричневый",
        "description": "Классическое хозяйственное мыло для стирки и удаления сложных пятен.",
        "variants": [("100 г", 0.6), ("200 г", 1.0), ("300 г", 1.35), ("500 г", 2.0), ("1 кг", 3.5)],
    },
    {
        "offer_id": "HH-FABRIC-CONDITIONER",
        "name": "Кондиционер для белья",
        "category_id": 28028922,
        "brand": "FreshWash",
        "price": 690.0,
        "color": "Розовый",
        "description": "Кондиционер с цветочным ароматом для мягкости и лёгкого глажения.",
        "variants": [("0.5 л", 0.65), ("1 л", 1.0), ("2 л", 1.7), ("5 л", 3.6), ("10 л", 6.5)],
    },
    {
        "offer_id": "HH-STAIN-REMOVER",
        "name": "Пятновыводитель",
        "category_id": 28028922,
        "brand": "FreshWash",
        "price": 590.0,
        "color": "Белый",
        "description": "Средство для удаления пятен с одежды и текстиля перед стиркой.",
        "variants": [("250 мл", 0.8), ("500 мл", 1.0), ("1 л", 1.6), ("2 л", 2.7), ("5 л", 5.2)],
    },
    {
        "offer_id": "HH-LAUNDRY-BAGS",
        "name": "Мешки для стирки",
        "category_id": 28028922,
        "brand": "FreshWash",
        "price": 390.0,
        "color": "Белый",
        "description": "Сетчатые мешки для деликатной стирки и хранения мелких вещей.",
        "variants": [("3 шт", 0.8), ("5 шт", 1.0), ("10 шт", 1.5), ("20 шт", 2.5), ("50 шт", 5.0)],
    },
    {
        "offer_id": "HH-DISH-SPONGES",
        "name": "Губки для посуды",
        "category_id": 28028923,
        "brand": "KitchenLine",
        "price": 290.0,
        "color": "Жёлтый",
        "description": "Плотные губки с абразивным слоем для мытья посуды и кухонных поверхностей.",
        "variants": [("3 шт", 0.8), ("5 шт", 1.0), ("10 шт", 1.5), ("20 шт", 2.4), ("50 шт", 4.8)],
    },
    {
        "offer_id": "HH-TRASH-BAGS",
        "name": "Мешки для мусора",
        "category_id": 28028923,
        "brand": "KitchenLine",
        "price": 390.0,
        "color": "Чёрный",
        "description": "Прочные мешки с завязками для бытового мусора.",
        "variants": [("20 шт", 1.0), ("30 шт", 1.35), ("50 шт", 1.9), ("60 шт", 2.3), ("100 шт", 3.4)],
    },
    {
        "offer_id": "HH-DISH-SOAP",
        "name": "Средство для мытья посуды",
        "category_id": 28028923,
        "brand": "KitchenLine",
        "price": 590.0,
        "color": "Оранжевый",
        "description": "Гель для посуды, хорошо удаляет жир и не сушит кожу рук.",
        "variants": [("0.5 л", 0.7), ("1 л", 1.0), ("2 л", 1.7), ("5 л", 3.6), ("10 л", 6.4)],
    },
    {
        "offer_id": "HH-NAPKINS",
        "name": "Столовые салфетки",
        "category_id": 28028923,
        "brand": "KitchenLine",
        "price": 290.0,
        "color": "Белый",
        "description": "Многослойные бумажные салфетки для сервировки стола.",
        "variants": [("50 шт", 0.8), ("100 шт", 1.0), ("200 шт", 1.6), ("300 шт", 2.2), ("500 шт", 3.4)],
    },
    {
        "offer_id": "HH-KITCHEN-TOWELS",
        "name": "Кухонное полотенце",
        "category_id": 28028923,
        "brand": "KitchenLine",
        "price": 490.0,
        "color": "Серый",
        "description": "Впитывающее вафельное полотенце для кухни.",
        "variants": [("1 шт", 0.8), ("2 шт", 1.0), ("3 шт", 1.3), ("5 шт", 1.9), ("10 шт", 3.2)],
    },
    {
        "offer_id": "HH-BATH-SET",
        "name": "Набор для ванной",
        "category_id": 28028924,
        "brand": "BathComfort",
        "price": 1290.0,
        "color": "Белый",
        "description": "Комплект аксессуаров для ванной комнаты в едином стиле.",
        "variants": [("3 предмета", 0.8), ("4 предмета", 1.0), ("5 предметов", 1.2), ("6 предметов", 1.4), ("8 предметов", 1.8)],
    },
    {
        "offer_id": "HH-BATH-MAT",
        "name": "Коврик для ванной",
        "category_id": 28028924,
        "brand": "BathComfort",
        "price": 790.0,
        "color": "Голубой",
        "description": "Мягкий нескользящий коврик с быстросохнущим ворсом.",
        "variants": [("40x60", 0.7), ("50x80", 1.0), ("60x90", 1.3), ("70x110", 1.6), ("80x120", 1.9)],
    },
    {
        "offer_id": "HH-STORAGE-BOX",
        "name": "Контейнер для хранения",
        "category_id": 28028925,
        "brand": "StoreWell",
        "price": 690.0,
        "color": "Прозрачный",
        "description": "Пластиковый контейнер с крышкой для домашних вещей и сезонного хранения.",
        "variants": [("5 л", 0.7), ("10 л", 1.0), ("20 л", 1.5), ("30 л", 2.0), ("50 л", 3.0)],
    },
    {
        "offer_id": "HH-LAUNDRY-ORGANIZER",
        "name": "Органайзер для белья",
        "category_id": 28028925,
        "brand": "StoreWell",
        "price": 1490.0,
        "color": "Бежевый",
        "description": "Складной органайзер с отделениями для сортировки и хранения белья.",
        "variants": [("30 л", 0.7), ("50 л", 1.0), ("70 л", 1.3), ("90 л", 1.6), ("100 л", 1.8)],
    },
    {
        "offer_id": "HH-HANGERS",
        "name": "Вешалки для одежды",
        "category_id": 28028925,
        "brand": "StoreWell",
        "price": 490.0,
        "color": "Чёрный",
        "description": "Набор прочных вешалок с нескользящим покрытием для гардероба.",
        "variants": [("10 шт", 0.8), ("20 шт", 1.0), ("30 шт", 1.3), ("50 шт", 1.9), ("100 шт", 3.3)],
    },
]

AUTO_PRODUCT_BASES = [
    {
        "offer_id": "AUTO-OIL-5W40",
        "name": "Motor Oil 5W-40",
        "category_id": 27028922,
        "brand": "DriveLine",
        "price": 3890.0,
        "color": "Янтарный",
        "description": "Синтетическое моторное масло 5W-40 для бензиновых и дизельных двигателей.",
        "variants": [("1 L", 0.34), ("4 L", 1.0), ("5 L", 1.18), ("20 L", 4.1)],
    },
    {
        "offer_id": "AUTO-COOLANT-G12",
        "name": "Antifreeze G12",
        "category_id": 27028922,
        "brand": "AutoCool",
        "price": 1490.0,
        "color": "Розовый",
        "description": "Готовый охлаждающий состав G12 для круглогодичной эксплуатации.",
        "variants": [("1 L", 0.45), ("5 L", 1.0), ("10 L", 1.85), ("20 L", 3.4)],
    },
    {
        "offer_id": "AUTO-BRAKE-PAD",
        "name": "Brake Pads",
        "category_id": 27028921,
        "brand": "StopLine",
        "price": 2790.0,
        "color": "Чёрный",
        "description": "Комплект тормозных колодок с низким уровнем шума и стабильным торможением.",
        "variants": [("Front", 1.0), ("Rear", 0.9), ("Ceramic", 1.3), ("Sport", 1.45)],
    },
    {
        "offer_id": "AUTO-CAR-MAT",
        "name": "Car Mats",
        "category_id": 27028921,
        "brand": "CleanAuto",
        "price": 3290.0,
        "color": "Чёрный",
        "description": "Комплект автомобильных ковриков с высоким бортом и антискользящим покрытием.",
        "variants": [("Black", 1.0), ("Grey", 1.0), ("3D", 1.22), ("Rubber", 0.88)],
    },
    {
        "offer_id": "AUTO-PHONE-HOLDER",
        "name": "Phone Holder",
        "category_id": 27028921,
        "brand": "GripDrive",
        "price": 1290.0,
        "color": "Чёрный",
        "description": "Держатель для смартфона в автомобиль с надёжной фиксацией.",
        "variants": [("Magnetic", 1.0), ("Wireless", 1.45), ("Dashboard", 1.1), ("Vent", 0.9)],
    },
    {
        "offer_id": "AUTO-CARE-KIT",
        "name": "Car Care Kit",
        "category_id": 27028921,
        "brand": "AutoClean",
        "price": 2190.0,
        "color": "Синий",
        "description": "Набор для ухода за кузовом и салоном автомобиля.",
        "variants": [("Basic", 1.0), ("Premium", 1.4), ("Winter", 1.15), ("Interior", 0.95)],
    },
    {
        "offer_id": "AUTO-DASH-CAM",
        "name": "Dash Cam",
        "category_id": 27028923,
        "brand": "RoadVision",
        "price": 6490.0,
        "color": "Чёрный",
        "description": "Видеорегистратор с ночной съёмкой и креплением на лобовое стекло.",
        "variants": [("Mini", 0.85), ("Pro", 1.0), ("4K", 1.35), ("Wi-Fi", 1.18)],
    },
    {
        "offer_id": "AUTO-LED-HEADLIGHT",
        "name": "LED Headlights",
        "category_id": 27028923,
        "brand": "BrightRoad",
        "price": 3490.0,
        "color": "Белый",
        "description": "Светодиодные лампы головного света с холодным белым оттенком.",
        "variants": [("H1", 1.0), ("H4", 1.08), ("H7", 1.0), ("H11", 1.05)],
    },
    {
        "offer_id": "AUTO-TIRE-INFLATOR",
        "name": "Tire Inflator",
        "category_id": 27028923,
        "brand": "AirDrive",
        "price": 4590.0,
        "color": "Серый",
        "description": "Портативный компрессор для подкачки шин с цифровым манометром.",
        "variants": [("Portable", 0.9), ("Digital", 1.0), ("Pro", 1.3), ("Compact", 0.82)],
    },
    {
        "offer_id": "AUTO-WINTER-TIRE",
        "name": "Winter Tire",
        "category_id": 27028924,
        "brand": "NordTire",
        "price": 7990.0,
        "color": "Чёрный",
        "description": "Зимняя шина с направленным рисунком протектора для уверенного сцепления.",
        "variants": [("205/55 R16", 0.82), ("215/60 R16", 0.95), ("225/45 R17", 1.1), ("235/55 R18", 1.35)],
    },
]


def _build_auto_product_seeds() -> list[dict[str, Any]]:
    rng = random.Random(AUTO_SEED)
    seeds: list[dict[str, Any]] = []
    colors = ["Чёрный", "Белый", "Серый", "Синий", "Зелёный", "Бежевый", "Красный", "Жёлтый"]

    for base in AUTO_PRODUCT_BASES:
        for variant_index, (variant, factor) in enumerate(base["variants"], start=1):
            product_number = len(seeds) + 1
            price = round(base["price"] * factor, 2)
            stock = {
                "fbo": {},
                "fbs": {201: (rng.randint(0, 30), rng.randint(0, 3))},
            }
            if rng.random() < 0.78:
                stock["fbo"][101] = (rng.randint(0, 18), rng.randint(0, 2))
            if rng.random() < 0.35:
                stock["fbo"][102] = (rng.randint(0, 8), rng.randint(0, 1))
            if not stock["fbo"]:
                stock["fbo"][101] = (0, 0)

            seeds.append({
                "product_id": 200000 + product_number,
                "sku": 600000 + product_number,
                "offer_id": f"{base['offer_id']}-{variant_index}",
                "name": f"{base['name']} · {variant}",
                "category_id": base["category_id"],
                "brand": base["brand"],
                "price": price,
                "old_price": round(price * 1.24, 2),
                "net_price": round(price * 0.52, 2),
                "photos": rng.randint(2, 5),
                "video": rng.random() < 0.4,
                "rating": round(rng.uniform(58.0, 95.0), 1),
                "color": base["color"] if variant_index == 1 else colors[product_number % len(colors)],
                "description": f"{base['description']} Вариант: {variant}.",
                "stock": stock,
                "in_transit": rng.randint(0, 4),
            })

    return seeds


AUTO_PRODUCT_SEEDS = _build_auto_product_seeds()


def _build_household_product_seeds() -> list[dict[str, Any]]:
    rng = random.Random(HOUSEHOLD_SEED)
    seeds: list[dict[str, Any]] = []
    colors = ["Голубой", "Белый", "Серый", "Зелёный", "Бежевый", "Синий", "Розовый", "Жёлтый"]

    for base in HOUSEHOLD_PRODUCT_BASES:
        for variant_index, (variant, factor) in enumerate(base["variants"], start=1):
            product_number = len(seeds) + 1
            price = round(base["price"] * factor, 2)
            stock = {
                "fbo": {},
                "fbs": {201: (rng.randint(0, 40), rng.randint(0, 4))},
            }
            if rng.random() < 0.8:
                stock["fbo"][101] = (rng.randint(0, 24), rng.randint(0, 2))
            if rng.random() < 0.4:
                stock["fbo"][102] = (rng.randint(0, 12), rng.randint(0, 1))
            if not stock["fbo"]:
                stock["fbo"][101] = (0, 0)

            seeds.append({
                "product_id": 300000 + product_number,
                "sku": 700000 + product_number,
                "offer_id": f"{base['offer_id']}-{variant_index}",
                "name": f"{base['name']} · {variant}",
                "category_id": base["category_id"],
                "brand": base["brand"],
                "price": price,
                "old_price": round(price * 1.22, 2),
                "net_price": round(price * 0.5, 2),
                "photos": rng.randint(2, 5),
                "video": rng.random() < 0.35,
                "rating": round(rng.uniform(60.0, 96.0), 1),
                "color": base["color"] if variant_index == 1 else colors[product_number % len(colors)],
                "description": f"{base['description']} Вариант: {variant}.",
                "stock": stock,
                "in_transit": rng.randint(0, 5),
            })

    return seeds


HOUSEHOLD_PRODUCT_SEEDS = _build_household_product_seeds()

CUSTOMER_NAMES = [
    "Анна Петрова",
    "Иван Смирнов",
    "Мария Кузнецова",
    "Дмитрий Волков",
    "Елена Соколова",
    "Алексей Морозов",
    "Ольга Новикова",
    "Сергей Фёдоров",
    "Наталья Орлова",
    "Павел Егоров",
]

REVIEW_TEXTS = [
    "Отличный товар, всё пришло быстро и в хорошей упаковке.",
    "Качество хорошее, но доставка заняла больше времени, чем ожидала.",
    "Пользуюсь неделю, пока всё нравится. Соответствует описанию.",
    "Не совсем подошёл размер, пришлось оформить возврат.",
    "Отличное соотношение цены и качества, рекомендую.",
    "Упаковка повреждена, но сам товар в порядке.",
    "Ожидал немного другого качества, но в целом нормально.",
    "Быстрая доставка, товар как на фото. Спасибо!",
]

FINANCE_TYPE_ROWS = [
    (1, "Продажа", "Начисление за проданный товар"),
    (2, "Комиссия за продажу", "Комиссия Ozon за продажу товара"),
    (3, "Логистика", "Услуги доставки и обработки отправления"),
    (4, "Хранение", "Хранение товара на складе"),
    (5, "Возврат", "Возврат или компенсация покупателю"),
    (6, "Штраф", "Штраф Ozon"),
    (7, "Выплата", "Выплата продавцу"),
    (8, "Корректировка", "Корректировка начислений"),
    (9, "Эквайринг", "Комиссия за эквайринг"),
    (10, "Прочие услуги", "Прочие услуги Ozon"),
]

CAMPAIGN_BASE_STATS = (
    {"impressions": 4200, "clicks": 110, "spend": 2500.0, "orders": 8, "revenue": 10500.0},
    {"impressions": 1800, "clicks": 45, "spend": 900.0, "orders": 4, "revenue": 5200.0},
    {"impressions": 9000, "clicks": 80, "spend": 700.0, "orders": 2, "revenue": 2500.0},
    {"impressions": 6000, "clicks": 50, "spend": 450.0, "orders": 1, "revenue": 1200.0},
)

HOUSEHOLD_REVIEW_TEXTS = [
    "Средство хорошо отмывает полы, запах приятный.",
    "Упаковка целая, доставка быстрая.",
    "Брала набор для дачи, всё пригодилось.",
    "Губки плотные, долго не размокают.",
    "Мешки прочные, завязки удобные.",
    "Контейнеры удобно складываются друг в друга.",
    "Полотенца хорошо впитывают воду.",
    "Коврик нескользящий, в ванной держится отлично.",
    "Вешалки крепкие, одежда не соскальзывает.",
    "Немного помята упаковка, товар в порядке.",
]

AUTO_REVIEW_TEXTS = [
    "Масло подошло, двигатель работает мягче.",
    "Доставка быстрая, упаковка целая.",
    "Установил сам, всё встало без доработок.",
    "Товар соответствует описанию, брал на подарок.",
    "Качество среднее, но за свои деньги нормально.",
    "Не подошло по размеру, оформил возврат.",
    "Крепления надёжные, держится хорошо.",
    "Пользуюсь месяц, замечаний нет.",
    "Пришло быстрее срока, спасибо продавцу.",
    "Есть мелкие царапины на упаковке, товар целый.",
]

STORE_PROFILES = [
    {
        "key": "nordic",
        "name": "Nordic Home Mock",
        "company_name": "Nordic Home Mock LLC",
        "client_id": CLIENT_ID,
        "api_key": API_KEY,
        "performance_client_id": PERFORMANCE_CLIENT_ID,
        "performance_client_secret": PERFORMANCE_CLIENT_SECRET,
        "inn": "123456789012",
        "ogrn": "1234567890123",
        "seed": SEED,
        "products": PRODUCT_SEEDS,
        "categories": CATEGORY_ROWS,
        "review_texts": REVIEW_TEXTS,
        "orders_start": datetime(2026, 7, 1, tzinfo=timezone.utc),
        "orders_min": 50,
        "orders_max": 50,
        "returns_count": 120,
        "reviews_count": 400,
        "reviews_strategy": "random",
        "product_age_days": 365,
        "review_window_days": 120,
        "campaign_prefix": "Nordic Home",
        "campaign_ids": ["900001", "900002", "900003", "900004"],
        "campaign_from_offsets": [365, 300, 120, 90],
        "campaign_history_days": 365,
        "review_id_base": 1000,
        "return_id_base": 910000,
        "campaign_object_sku_count": 12,
        "campaign_object_banner_count": 8,
        "db_suffix": "",
    },
    {
        "key": "auto",
        "name": "AutoDrive Mock",
        "company_name": "AutoDrive Mock LLC",
        "client_id": "1000002",
        "api_key": "mock-ozon-auto-api-key",
        "performance_client_id": "mock-performance-auto@advertising.performance.ozon.ru",
        "performance_client_secret": "mock-performance-auto-secret",
        "inn": "234567890123",
        "ogrn": "2345678901234",
        "seed": AUTO_SEED,
        "products": AUTO_PRODUCT_SEEDS,
        "categories": AUTO_CATEGORY_ROWS,
        "review_texts": AUTO_REVIEW_TEXTS,
        "orders_start": datetime(2026, 10, 1, tzinfo=timezone.utc),
        "orders_min": 1,
        "orders_max": 10,
        "returns_count": 15,
        "reviews_count": 120,
        "reviews_strategy": "round_robin",
        "product_age_days": None,
        "review_window_days": None,
        "campaign_prefix": "AutoDrive",
        "campaign_ids": ["920001", "920002", "920003", "920004"],
        "campaign_from_offsets": [None, None, None, None],
        "campaign_history_days": None,
        "review_id_base": 2000,
        "return_id_base": 920000,
        "campaign_object_sku_count": 12,
        "campaign_object_banner_count": 8,
        "db_suffix": "-auto",
    },
    {
        "key": "household",
        "name": "Хозтовары",
        "company_name": "Хозтовары",
        "client_id": "1000003",
        "api_key": "mock-ozon-household-api-key",
        "performance_client_id": "mock-performance-household@advertising.performance.ozon.ru",
        "performance_client_secret": "mock-performance-household-secret",
        "inn": "345678901234",
        "ogrn": "3456789012345",
        "seed": HOUSEHOLD_SEED,
        "products": HOUSEHOLD_PRODUCT_SEEDS,
        "categories": HOUSEHOLD_CATEGORY_ROWS,
        "review_texts": HOUSEHOLD_REVIEW_TEXTS,
        "orders_start": datetime(2026, 12, 25, tzinfo=timezone.utc),
        "orders_min": 30,
        "orders_max": 50,
        "returns_count": 8,
        "return_min_age_days": 1,
        "return_delay_min_days": 1,
        "return_delay_max_days": 2,
        "reviews_count": 160,
        "reviews_strategy": "round_robin",
        "product_age_days": None,
        "review_window_days": None,
        "campaign_prefix": "Хозтовары",
        "campaign_ids": ["930001", "930002", "930003", "930004"],
        "campaign_from_offsets": [None, None, None, None],
        "campaign_history_days": None,
        "review_id_base": 3000,
        "return_id_base": 930000,
        "campaign_object_sku_count": 12,
        "campaign_object_banner_count": 8,
        "db_suffix": "-household",
    },
]


def utcnow() -> datetime:
    return datetime.now(timezone.utc).replace(microsecond=0)


def iso(value: datetime) -> str:
    return value.astimezone(timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z")


def day(value: datetime) -> str:
    return value.astimezone(timezone.utc).date().isoformat()


def connect(path: str | Path) -> sqlite3.Connection:
    path = Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    conn = sqlite3.connect(path, timeout=30)
    conn.row_factory = sqlite3.Row
    conn.execute("PRAGMA foreign_keys = ON")
    conn.execute("PRAGMA journal_mode = WAL")
    conn.execute("PRAGMA busy_timeout = 5000")
    return conn


def _insert_json(conn: sqlite3.Connection, table: str, columns: dict[str, Any], json_columns: set[str]) -> None:
    names = ", ".join(columns)
    placeholders = ", ".join("?" for _ in columns)
    values = [json.dumps(value, ensure_ascii=False) if key in json_columns else value for key, value in columns.items()]
    conn.execute(f"INSERT INTO {table} ({names}) VALUES ({placeholders})", values)


def _init_schema(conn: sqlite3.Connection) -> None:
    conn.executescript(
        """
        CREATE TABLE store (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            name TEXT NOT NULL,
            company_name TEXT NOT NULL,
            client_id TEXT NOT NULL,
            api_key TEXT NOT NULL,
            performance_client_id TEXT NOT NULL,
            performance_client_secret TEXT NOT NULL,
            currency TEXT NOT NULL,
            tax_system TEXT NOT NULL,
            subscription_type TEXT NOT NULL,
            subscription_premium INTEGER NOT NULL,
            inn TEXT NOT NULL,
            ogrn TEXT NOT NULL,
            seeded_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );

        CREATE TABLE categories (
            category_id INTEGER PRIMARY KEY,
            name TEXT NOT NULL,
            type_id INTEGER NOT NULL,
            type_name TEXT NOT NULL
        );

        CREATE TABLE attributes (
            category_id INTEGER NOT NULL,
            type_id INTEGER NOT NULL,
            attribute_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            is_required INTEGER NOT NULL DEFAULT 0,
            dictionary_id INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (category_id, type_id, attribute_id)
        );

        CREATE TABLE products (
            product_id INTEGER PRIMARY KEY,
            sku INTEGER UNIQUE NOT NULL,
            offer_id TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL,
            category_id INTEGER NOT NULL,
            type_id INTEGER NOT NULL,
            brand TEXT,
            price REAL NOT NULL,
            old_price REAL NOT NULL,
            net_price REAL NOT NULL,
            min_price REAL NOT NULL,
            description TEXT NOT NULL,
            images_json TEXT NOT NULL,
            barcodes_json TEXT NOT NULL,
            attributes_json TEXT NOT NULL,
            rating REAL NOT NULL,
            rating_groups_json TEXT NOT NULL,
            has_video INTEGER NOT NULL DEFAULT 0,
            archived INTEGER NOT NULL DEFAULT 0,
            visibility TEXT NOT NULL DEFAULT 'VISIBLE',
            status TEXT NOT NULL DEFAULT 'active',
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );

        CREATE TABLE warehouses (
            warehouse_id INTEGER PRIMARY KEY,
            name TEXT NOT NULL,
            short_name TEXT NOT NULL,
            scheme TEXT NOT NULL,
            cluster_id INTEGER NOT NULL,
            cluster_name TEXT NOT NULL,
            address TEXT NOT NULL,
            timezone TEXT NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            is_for_supply INTEGER NOT NULL DEFAULT 1,
            warehouse_type TEXT NOT NULL
        );

        CREATE TABLE stocks (
            product_id INTEGER NOT NULL,
            scheme TEXT NOT NULL,
            warehouse_id INTEGER NOT NULL,
            present INTEGER NOT NULL DEFAULT 0,
            reserved INTEGER NOT NULL DEFAULT 0,
            in_transit INTEGER NOT NULL DEFAULT 0,
            available INTEGER NOT NULL DEFAULT 0,
            ads REAL NOT NULL DEFAULT 0,
            idc REAL NOT NULL DEFAULT 0,
            turnover REAL NOT NULL DEFAULT 0,
            PRIMARY KEY (product_id, scheme, warehouse_id)
        );

        CREATE TABLE postings (
            posting_number TEXT PRIMARY KEY,
            order_number TEXT NOT NULL,
            order_id INTEGER NOT NULL,
            scheme TEXT NOT NULL,
            status TEXT NOT NULL,
            created_at TEXT NOT NULL,
            in_process_at TEXT NOT NULL,
            shipment_date TEXT,
            delivery_date TEXT,
            updated_at TEXT NOT NULL,
            payload_json TEXT NOT NULL
        );
        CREATE INDEX idx_postings_scheme_date ON postings (scheme, in_process_at);
        CREATE INDEX idx_postings_order ON postings (order_number);

        CREATE TABLE returns (
            return_id INTEGER PRIMARY KEY,
            posting_number TEXT NOT NULL,
            order_number TEXT NOT NULL,
            scheme TEXT NOT NULL,
            type TEXT NOT NULL,
            return_date TEXT NOT NULL,
            visual_change_moment TEXT NOT NULL,
            storage_tariffication_start_date TEXT,
            payload_json TEXT NOT NULL
        );
        CREATE INDEX idx_returns_date ON returns (return_date);

        CREATE TABLE finance_types (
            type_id INTEGER PRIMARY KEY,
            name TEXT NOT NULL,
            description TEXT NOT NULL
        );

        CREATE TABLE finance_accruals (
            accrual_id INTEGER PRIMARY KEY,
            accrual_date TEXT NOT NULL,
            posting_number TEXT,
            unit_number TEXT,
            type_id INTEGER NOT NULL,
            accrual_category TEXT NOT NULL DEFAULT 'POSTING',
            sku INTEGER,
            quantity INTEGER,
            seller_price REAL,
            amount REAL NOT NULL,
            currency TEXT NOT NULL DEFAULT 'RUB'
        );
        CREATE INDEX idx_finance_date ON finance_accruals (accrual_date);
        CREATE INDEX idx_finance_posting ON finance_accruals (posting_number);

        CREATE TABLE reviews (
            review_id TEXT PRIMARY KEY,
            sku INTEGER NOT NULL,
            rating INTEGER NOT NULL,
            published_at TEXT NOT NULL,
            status TEXT NOT NULL,
            payload_json TEXT NOT NULL
        );
        CREATE INDEX idx_reviews_date ON reviews (published_at);

        CREATE TABLE review_comments (
            comment_id TEXT PRIMARY KEY,
            review_id TEXT NOT NULL,
            published_at TEXT NOT NULL,
            is_owner INTEGER NOT NULL DEFAULT 0,
            payload_json TEXT NOT NULL
        );
        CREATE INDEX idx_review_comments_review ON review_comments (review_id);

        CREATE TABLE campaigns (
            campaign_id TEXT PRIMARY KEY,
            title TEXT NOT NULL,
            payment_type TEXT NOT NULL,
            state TEXT NOT NULL,
            adv_object_type TEXT NOT NULL,
            from_date TEXT NOT NULL,
            to_date TEXT NOT NULL,
            payload_json TEXT NOT NULL
        );

        CREATE TABLE campaign_stats (
            campaign_id TEXT NOT NULL,
            date TEXT NOT NULL,
            impressions INTEGER NOT NULL,
            clicks INTEGER NOT NULL,
            spend REAL NOT NULL,
            orders INTEGER NOT NULL,
            revenue REAL NOT NULL,
            PRIMARY KEY (campaign_id, date)
        );

        CREATE TABLE campaign_objects (
            campaign_id TEXT NOT NULL,
            sku INTEGER,
            product_id INTEGER,
            offer_id TEXT,
            object_id TEXT,
            name TEXT,
            PRIMARY KEY (campaign_id, object_id)
        );

        CREATE TABLE report_jobs (
            uuid TEXT PRIMARY KEY,
            kind TEXT NOT NULL,
            campaigns_json TEXT NOT NULL,
            date_from TEXT,
            date_to TEXT,
            group_by TEXT NOT NULL DEFAULT 'NO_GROUP_BY',
            state TEXT NOT NULL,
            link TEXT,
            error TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );

        CREATE TABLE performance_tokens (
            token TEXT PRIMARY KEY,
            expires_at TEXT NOT NULL,
            created_at TEXT NOT NULL
        );
        """
    )


def _rating_groups(product: dict[str, Any]) -> list[dict[str, Any]]:
    photos = int(product["photos"])
    has_video = bool(product["video"])
    description_length = len(product["description"])
    attribute_count = 1 + (1 if product["brand"] else 0) + (1 if product.get("color") else 0) + 2

    return [
        {
            "key": "media",
            "name": "Медиа",
            "rating": round((min(photos, 7) * 8) + (22 if has_video else 0), 1),
            "weight": 25,
            "conditions": [
                {
                    "key": "media_images_2",
                    "description": "Добавлено 2 изображения",
                    "fulfilled": photos >= 2,
                    "cost": 50,
                },
                {
                    "key": "media_video",
                    "description": "Добавлено видео",
                    "fulfilled": has_video,
                    "cost": 15,
                },
            ],
            "improve_attributes": [],
            "improve_at_least": 0,
        },
        {
            "key": "important_attributes",
            "name": "Важные атрибуты",
            "rating": 50 if attribute_count >= 2 else 0,
            "weight": 30,
            "conditions": [
                {
                    "key": "important_2",
                    "description": "Заполнено 2 атрибута и более",
                    "fulfilled": attribute_count >= 2,
                    "cost": 50,
                },
                {
                    "key": "important_50_percent",
                    "description": "Заполнено более 50% атрибутов",
                    "fulfilled": attribute_count >= 4,
                    "cost": 25,
                },
            ],
            "improve_attributes": [],
            "improve_at_least": 2,
        },
        {
            "key": "other_attributes",
            "name": "Остальные атрибуты",
            "rating": 50 if attribute_count >= 4 else 0,
            "weight": 25,
            "conditions": [
                {
                    "key": "other_2",
                    "description": "Заполнено 2 атрибута и более",
                    "fulfilled": attribute_count >= 4,
                    "cost": 50,
                },
            ],
            "improve_attributes": [],
            "improve_at_least": 1,
        },
        {
            "key": "text",
            "name": "Текстовое описание",
            "rating": 100 if description_length >= 500 else (50 if description_length >= 100 else 0),
            "weight": 20,
            "conditions": [
                {
                    "key": "text_annotation_100_chars",
                    "description": "Аннотация более 100 знаков",
                    "fulfilled": description_length >= 100,
                    "cost": 25,
                },
                {
                    "key": "text_annotation_500_chars",
                    "description": "Аннотация более 500 знаков",
                    "fulfilled": description_length >= 500,
                    "cost": 25,
                },
            ],
            "improve_attributes": [],
            "improve_at_least": 1,
        },
    ]


def _attributes_json(product: dict[str, Any]) -> list[dict[str, Any]]:
    attributes: list[dict[str, Any]] = []
    if product["brand"]:
        attributes.append(
            {
                "id": 85,
                "complex_id": 0,
                "values": [{"dictionary_value_id": 0, "value": product["brand"]}],
            }
        )
    attributes.append(
        {
            "id": 9048,
            "complex_id": 0,
            "values": [{"dictionary_value_id": 0, "value": product["name"]}],
        }
    )
    if product.get("color"):
        attributes.append(
            {
                "id": 10096,
                "complex_id": 0,
                "values": [{"dictionary_value_id": 0, "value": product["color"]}],
            }
        )
    attributes.extend(
        [
            {
                "id": 4385,
                "complex_id": 0,
                "values": [{"dictionary_value_id": 0, "value": "12 месяцев"}],
            },
            {
                "id": 4389,
                "complex_id": 0,
                "values": [{"dictionary_value_id": 0, "value": "Китай"}],
            },
            {
                "id": 5076,
                "complex_id": 0,
                "values": [{"dictionary_value_id": 0, "value": product["brand"] or "Не указан"}],
            },
        ]
    )
    return attributes


def _status_for_age(rng: random.Random, days_ago: int) -> str:
    roll = rng.random()
    if days_ago > 20:
        if roll < 0.86:
            return "delivered"
        if roll < 0.92:
            return "cancelled"
        return "delivering"
    if days_ago > 3:
        if roll < 0.55:
            return "delivered"
        if roll < 0.86:
            return "delivering"
        if roll < 0.96:
            return "awaiting_deliver"
        return "awaiting_packaging"
    if roll < 0.35:
        return "awaiting_packaging"
    if roll < 0.70:
        return "awaiting_deliver"
    if roll < 0.95:
        return "delivering"
    return "delivered"


SUBSTATUS = {
    "awaiting_packaging": "posting_packing",
    "awaiting_deliver": "posting_transferring_to_delivery",
    "delivering": "posting_in_carriage",
    "delivered": "posting_delivered",
    "cancelled": "posting_cancelled",
}


def _make_posting(
    rng: random.Random,
    seed_now: datetime,
    order_index: int,
    items: list[dict[str, Any]],
    scheme: str,
    suffix: int,
    status: str,
    order_time: datetime,
    client_id: str = CLIENT_ID,
) -> dict[str, Any]:
    order_number = f"{client_id}-{order_index:06d}"
    posting_number = f"{order_number}-{suffix}"
    order_id = 700000 + order_index
    in_process_at = min(order_time + timedelta(minutes=rng.randint(1, 90)), seed_now)
    shipment_date = in_process_at + timedelta(days=1, hours=rng.randint(0, 8))
    delivery_date = in_process_at + timedelta(days=rng.randint(2, 7))
    warehouse = 201 if scheme == "fbs" else rng.choice([101, 102])
    warehouse_name = "Склад продавца (FBS)" if scheme == "fbs" else "Хоругвино (FBO)"
    customer = None
    if scheme == "fbs":
        customer = {
            "name": rng.choice(CUSTOMER_NAMES),
            "customer_id": 300000 + rng.randint(1, 9999),
            "phone": "+7 900 000-00-00",
            "customer_email": "customer@example.test",
            "address": {
                "address_tail": "Москва, ул. Тестовая, 1",
                "city": "Москва",
                "country": "Россия",
                "region": "Москва",
                "zip_code": "100000",
            },
        }
    products_payload = []
    financial_products = []
    total_discount_value = 0.0
    for item in items:
        product = item["product"]
        quantity = item["quantity"]
        price = float(product["price"])
        old_price = float(product["old_price"])
        commission_percent = 15
        commission_amount = round(price * commission_percent / 100, 2)
        payout = round(price - commission_amount, 2)
        products_payload.append(
            {
                "sku": product["sku"],
                "offer_id": product["offer_id"],
                "name": product["name"],
                "quantity": quantity,
                "price": {"amount": str(price), "currency": CURRENCY},
            }
        )
        discount_value = round(old_price - price, 2)
        total_discount_value += discount_value * quantity
        financial_products.append(
            {
                "actions": [],
                "commission": {"amount": commission_amount, "currency": CURRENCY, "percent": commission_percent},
                "old_price": old_price,
                "payout": payout,
                "price": price,
                "product_id": product["sku"],
                "quantity": quantity,
                "total_discount_percent": round(discount_value / old_price * 100, 2) if old_price else 0,
                "total_discount_value": discount_value,
                **({"customer_price": {"amount": str(price), "currency": CURRENCY}} if scheme == "fbs" else {}),
            }
        )

    financial_data = {
        "cluster_from": "Москва",
        "cluster_to": "Москва",
        "products": financial_products,
    }
    analytics_data = {
        "city": "Москва",
        "delivery_type": "Доставка Ozon",
        "is_legal": False,
        "is_premium": False,
        "payment_type_group_name": "картой онлайн",
        "warehouse": warehouse_name,
        "warehouse_id": warehouse,
        "warehouse_name": warehouse_name,
    }
    delivery_method = {
        "id": 5001,
        "name": "Доставка Ozon",
        "tpl_provider": "Ozon",
        "tpl_provider_id": 1,
        "warehouse": warehouse_name,
        "warehouse_id": warehouse,
    }
    cancellation = None
    if status == "cancelled":
        cancellation = {
            "affect_cancellation_rating": False,
            "cancel_reason": "Покупатель отменил заказ",
            "cancel_reason_id": 402,
            "cancellation_initiator": "Покупатель",
            "cancellation_type": "customer",
            "cancelled_after_ship": False,
        }

    return {
        "posting_number": posting_number,
        "order_number": order_number,
        "order_id": order_id,
        "status": status,
        "substatus": SUBSTATUS.get(status, "posting_created"),
        "delivery_schema": "FBS" if scheme == "fbs" else "FBO",
        "in_process_at": iso(in_process_at),
        **({"created_at": iso(order_time)} if scheme == "fbo" else {}),
        "shipment_date": iso(shipment_date),
        "delivering_date": iso(shipment_date),
        "delivery_date": iso(delivery_date),
        "products": products_payload,
        "financial_data": financial_data,
        "analytics_data": analytics_data,
        "delivery_method": delivery_method,
        **({"customer": customer} if scheme == "fbs" else {}),
        "cancellation": cancellation,
        "tracking_number": f"TRK{order_index:08d}" if status in {"delivering", "delivered"} else None,
        "is_multibox": False,
        "is_click_and_collect": False,
        "is_express": False,
        "external_order": {"is_external": False, "platform_name": None},
        "total_discount_value": round(total_discount_value, 2),
    }


def _seed(conn: sqlite3.Connection, profile: dict[str, Any] | None = None) -> None:
    profile = profile or STORE_PROFILES[0]
    rng = random.Random(profile["seed"])
    now = utcnow()
    products = profile["products"]
    client_id = profile["client_id"]
    orders_start = profile["orders_start"]
    product_age_days = profile["product_age_days"]
    if product_age_days is None:
        product_age_days = max(0, (now.date() - orders_start.date()).days)
    review_window_days = profile["review_window_days"]
    if review_window_days is None:
        review_window_days = min(120, max(0, (now.date() - orders_start.date()).days))
    campaign_history_days = profile["campaign_history_days"]
    if campaign_history_days is None:
        campaign_history_days = min(365, max(0, (now.date() - orders_start.date()).days))
    campaign_from_offsets = [
        campaign_history_days if offset is None else offset
        for offset in profile["campaign_from_offsets"]
    ]

    _insert_json(
        conn,
        "store",
        {
            "id": 1,
            "name": profile["name"],
            "company_name": profile["company_name"],
            "client_id": client_id,
            "api_key": profile["api_key"],
            "performance_client_id": profile["performance_client_id"],
            "performance_client_secret": profile["performance_client_secret"],
            "currency": CURRENCY,
            "tax_system": "USN",
            "subscription_type": "PREMIUM_PRO",
            "subscription_premium": 1,
            "inn": profile["inn"],
            "ogrn": profile["ogrn"],
            "seeded_at": iso(now),
            "updated_at": iso(now),
        },
        set(),
    )

    category_types = {}
    for category_id, name, type_id, type_name in profile["categories"]:
        category_types[category_id] = type_id
        conn.execute(
            "INSERT INTO categories (category_id, name, type_id, type_name) VALUES (?, ?, ?, ?)",
            (category_id, name, type_id, type_name),
        )
        for attribute_id, attribute_name, is_required, dictionary_id in ATTRIBUTE_ROWS:
            conn.execute(
                """
                INSERT INTO attributes
                    (category_id, type_id, attribute_id, name, is_required, dictionary_id)
                VALUES (?, ?, ?, ?, ?, ?)
                """,
                (category_id, type_id, attribute_id, attribute_name, int(is_required), dictionary_id),
            )

    for product in products:
        images = [
            f"https://mock-ozon.local/images/{product['sku']}-{index}.jpg"
            for index in range(1, product["photos"] + 1)
        ]
        attributes = _attributes_json(product)
        created_at = now - timedelta(days=product_age_days)
        _insert_json(
            conn,
            "products",
            {
                "product_id": product["product_id"],
                "sku": product["sku"],
                "offer_id": product["offer_id"],
                "name": product["name"],
                "category_id": product["category_id"],
                "type_id": category_types[product["category_id"]],
                "brand": product["brand"],
                "price": product["price"],
                "old_price": product["old_price"],
                "net_price": product["net_price"],
                "min_price": round(product["price"] * 0.9, 2),
                "description": product["description"],
                "images_json": images,
                "barcodes_json": [f"2000{product['sku']:07d}"],
                "attributes_json": attributes,
                "rating": product["rating"],
                "rating_groups_json": _rating_groups(product),
                "has_video": int(product["video"]),
                "archived": 0,
                "visibility": "VISIBLE",
                "status": "active",
                "created_at": iso(created_at),
                "updated_at": iso(created_at + timedelta(days=1)),
            },
            {"images_json", "barcodes_json", "attributes_json", "rating_groups_json"},
        )

    # Insert the stock rows separately so we can derive analytics values.
    conn.execute("DELETE FROM stocks")
    for product in products:
        for scheme, warehouses in product["stock"].items():
            for warehouse_id, (present, reserved) in warehouses.items():
                available = max(0, present - reserved)
                in_transit = product.get("in_transit", 0) if scheme == "fbo" and warehouse_id == 101 else 0
                ads = round((present + reserved) / 30, 2)
                idc = round(available / max(1.0, ads), 1) if available else 0
                turnover = round((present + reserved) / max(1.0, ads), 1) if ads else 0
                conn.execute(
                    """
                    INSERT INTO stocks
                        (product_id, scheme, warehouse_id, present, reserved, in_transit, available, ads, idc, turnover)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    """,
                    (
                        product["product_id"],
                        scheme,
                        warehouse_id,
                        present,
                        reserved,
                        in_transit,
                        available,
                        ads,
                        idc,
                        turnover,
                    ),
                )

    for warehouse_id, name, short_name, scheme, cluster_id, cluster_name, address, tz, active, for_supply, wh_type in WAREHOUSE_ROWS:
        conn.execute(
            """
            INSERT INTO warehouses
                (warehouse_id, name, short_name, scheme, cluster_id, cluster_name, address, timezone,
                 is_active, is_for_supply, warehouse_type)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            """,
            (warehouse_id, name, short_name, scheme, cluster_id, cluster_name, address, tz, active, for_supply, wh_type),
        )

    # Orders / postings.
    postings: list[tuple[str, str, str, str, str, str, str, str, str]] = []
    delivered_postings: list[dict[str, Any]] = []
    order_index = 0
    simulation_start = orders_start
    if simulation_start > now:
        simulation_start = now.replace(hour=0, minute=0, second=0, microsecond=0)
    day_cursor = simulation_start

    while day_cursor.date() <= now.date():
        day_end = min(day_cursor + timedelta(days=1), now)
        day_seconds = max(1, int((day_end - day_cursor).total_seconds()))
        order_seconds = max(1, day_seconds - 6000) if day_seconds > 7200 else max(1, day_seconds // 2)
        days_ago = (now.date() - day_cursor.date()).days

        for _day_order in range(rng.randint(profile["orders_min"], profile["orders_max"])):
            order_index += 1
            order_time = day_cursor + timedelta(seconds=rng.randrange(order_seconds))
            scheme = "fbs" if rng.random() < 0.68 else "fbo"
            status = _status_for_age(rng, days_ago)
            item_count = 1 if rng.random() < 0.68 else (2 if rng.random() < 0.85 else 3)
            products_for_order = rng.sample(products, item_count)
            items = [{"product": product, "quantity": rng.choice([1, 1, 1, 2])} for product in products_for_order]
            groups = [items]
            if order_index % 37 == 0 and len(items) > 1:
                groups = [[items[0]], items[1:]]
            for group_index, group in enumerate(groups, start=1):
                payload = _make_posting(
                    rng,
                    now,
                    order_index,
                    group,
                    scheme,
                    group_index,
                    status,
                    order_time,
                    client_id,
                )
                conn.execute(
                    """
                    INSERT INTO postings
                        (posting_number, order_number, order_id, scheme, status, created_at, in_process_at,
                         shipment_date, delivery_date, updated_at, payload_json)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    """,
                    (
                        payload["posting_number"],
                        payload["order_number"],
                        payload["order_id"],
                        scheme,
                        status,
                        payload.get("created_at") or payload["in_process_at"],
                        payload["in_process_at"],
                        payload.get("shipment_date"),
                        payload.get("delivery_date"),
                        payload["in_process_at"],
                        json.dumps(payload, ensure_ascii=False),
                    ),
                )
                if status == "delivered":
                    delivered_postings.append(payload)

        day_cursor += timedelta(days=1)

    # Returns.
    return_min_age_days = max(0, int(profile.get("return_min_age_days", 40)))
    return_delay_min_days = max(0, int(profile.get("return_delay_min_days", 3)))
    return_delay_max_days = max(return_delay_min_days, int(profile.get("return_delay_max_days", 30)))
    return_min_age_days = max(return_min_age_days, return_delay_max_days)
    return_candidates = [
        posting
        for posting in delivered_postings
        if posting["in_process_at"][:10] <= (now - timedelta(days=return_min_age_days)).date().isoformat()
    ]
    return_postings = rng.sample(
        return_candidates,
        min(profile["returns_count"], len(return_candidates)),
    )
    return_payloads: list[dict[str, Any]] = []
    for index, posting in enumerate(return_postings, start=1):
        product = next(
            (p for p in products if p["sku"] == posting["products"][0]["sku"]),
            products[0],
        )
        return_time = datetime.fromisoformat(posting["in_process_at"].replace("Z", "+00:00")) + timedelta(
            days=rng.randint(return_delay_min_days, return_delay_max_days),
            hours=rng.randint(0, 12),
        )
        if return_time > now:
            return_time = now - timedelta(hours=1)
        return_payload = {
            "id": profile["return_id_base"] + index,
            "company_id": int(client_id),
            "order_id": posting["order_id"],
            "order_number": posting["order_number"],
            "posting_number": posting["posting_number"],
            "schema": posting["delivery_schema"],
            "type": ["FullReturn", "ClientReturn", "PartialReturn"][(index - 1) % 3],
            "return_reason_name": ["Не подошёл размер", "Покупатель передумал", "Повреждена упаковка"][(index - 1) % 3],
            "product": {
                "sku": product["sku"],
                "offer_id": product["offer_id"],
                "name": product["name"],
                "price": {"currency_code": CURRENCY, "price": product["price"]},
                "price_without_commission": {"currency_code": CURRENCY, "price": round(product["price"] * 0.85, 2)},
                "commission_percent": 15,
                "commission": {"currency_code": CURRENCY, "price": round(product["price"] * 0.15, 2)},
                "quantity": 1,
            },
            "logistic": {
                "return_date": iso(return_time),
                "technical_return_moment": iso(return_time + timedelta(days=1)),
                "final_moment": iso(return_time + timedelta(days=3)),
                "barcode": f"RET{profile['return_id_base'] + index}",
            },
            "visual": {
                "status": {"id": 3, "display_name": "В пункте выдачи", "sys_name": "ArrivedAtReturnPlace"},
                "change_moment": iso(return_time + timedelta(days=1)),
            },
            "storage": {
                "sum": {"currency_code": CURRENCY, "price": 0},
                "tariffication_first_date": iso(return_time + timedelta(days=1)),
                "tariffication_start_date": iso(return_time + timedelta(days=2)),
                "arrived_moment": iso(return_time + timedelta(days=1)),
                "days": 2,
                "utilization_sum": {"currency_code": CURRENCY, "price": 0},
            },
            "place": {"id": 101, "name": "Хоругвино (FBO)", "address": "Московская область"},
            "target_place": {"id": 201, "name": "Склад продавца (FBS)", "address": "Москва"},
            "compensation_status": {
                "status": {"id": 1, "display_name": "Отправлена на компенсацию", "sys_name": "Sent"},
                "change_moment": iso(return_time + timedelta(days=2)),
            },
            "additional_info": {"is_opened": False, "is_super_econom": False},
        }
        return_payloads.append(return_payload)
        conn.execute(
            """
            INSERT INTO returns
                (return_id, posting_number, order_number, scheme, type, return_date, visual_change_moment,
                 storage_tariffication_start_date, payload_json)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            """,
            (
                return_payload["id"],
                return_payload["posting_number"],
                return_payload["order_number"],
                return_payload["schema"],
                return_payload["type"],
                iso(return_time),
                return_payload["visual"]["change_moment"],
                return_payload["storage"]["tariffication_start_date"],
                json.dumps(return_payload, ensure_ascii=False),
            ),
        )

    for type_id, name, description in FINANCE_TYPE_ROWS:
        conn.execute(
            "INSERT INTO finance_types (type_id, name, description) VALUES (?, ?, ?)",
            (type_id, name, description),
        )

    # Finance accruals.
    accrual_id = 100000
    monthly_net: dict[str, float] = {}
    product_by_sku = {p["sku"]: p for p in products}
    for posting_row in conn.execute("SELECT payload_json FROM postings").fetchall():
        posting = json.loads(posting_row["payload_json"])
        if posting["status"] == "cancelled":
            continue
        accrual_day = posting["in_process_at"][:10]
        for item in posting["financial_data"]["products"]:
            sku = item["product_id"]
            product = product_by_sku.get(sku, products[0])
            quantity = int(item["quantity"])
            amount = round(float(item["price"]) * quantity, 2)
            logistics = -round((80.0 if posting["delivery_schema"] == "FBS" else 95.0) * quantity, 2)
            rows = [
                (1, "POSTING", amount),
                (2, "POSTING", -round(amount * 0.15, 2)),
                (3, "POSTING", logistics),
                (4, "POSTING", -round(amount * 0.01, 2)),
                (9, "POSTING", -round(amount * 0.015, 2)),
            ]
            for type_id, category, row_amount in rows:
                accrual_id += 1
                conn.execute(
                    """
                    INSERT INTO finance_accruals
                        (accrual_id, accrual_date, posting_number, unit_number, type_id, accrual_category,
                         sku, quantity, seller_price, amount, currency)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    """,
                    (
                        accrual_id,
                        accrual_day,
                        posting["posting_number"],
                        posting["posting_number"],
                        type_id,
                        category,
                        sku,
                        quantity,
                        product["price"],
                        row_amount,
                        CURRENCY,
                    ),
                )
                monthly_net[accrual_day[:7]] = monthly_net.get(accrual_day[:7], 0.0) + row_amount

    # Refunds for returns.
    for return_payload in return_payloads:
        accrual_day = return_payload["logistic"]["return_date"][:10]
        product = return_payload["product"]
        amount = -round(float(product["price"]["price"]), 2)
        accrual_id += 1
        conn.execute(
            """
            INSERT INTO finance_accruals
                (accrual_id, accrual_date, posting_number, unit_number, type_id, accrual_category,
                 sku, quantity, seller_price, amount, currency)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            """,
            (
                accrual_id,
                accrual_day,
                return_payload["posting_number"],
                return_payload["posting_number"],
                5,
                "POSTING",
                product["sku"],
                1,
                product["price"]["price"],
                amount,
                CURRENCY,
            ),
        )
        monthly_net[accrual_day[:7]] = monthly_net.get(accrual_day[:7], 0.0) + amount

    # Monthly payouts and a couple of example service accruals.
    for month in sorted(monthly_net):
        month_start = datetime.fromisoformat(f"{month}-01").replace(tzinfo=timezone.utc)
        payout_date = month_start + timedelta(days=45)
        if payout_date > now:
            continue
        net = monthly_net[month]
        if net > 0:
            accrual_id += 1
            payout_amount = -round(net * 0.9, 2)
            conn.execute(
                """
                INSERT INTO finance_accruals
                    (accrual_id, accrual_date, posting_number, unit_number, type_id, accrual_category,
                     sku, quantity, seller_price, amount, currency)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                """,
                (
                    accrual_id,
                    day(payout_date),
                    None,
                    f"PAYOUT-{month}",
                    7,
                    "NON_ITEM",
                    None,
                    None,
                    None,
                    payout_amount,
                    CURRENCY,
                ),
            )
        if net > 0:
            accrual_id += 1
            conn.execute(
                """
                INSERT INTO finance_accruals
                    (accrual_id, accrual_date, posting_number, unit_number, type_id, accrual_category,
                     sku, quantity, seller_price, amount, currency)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                """,
                (
                    accrual_id,
                    day(month_start + timedelta(days=20)),
                    None,
                    f"ADJUSTMENT-{month}",
                    8,
                    "NON_ITEM",
                    None,
                    None,
                    None,
                    round(net * 0.001, 2),
                    CURRENCY,
                ),
            )

    # Reviews.
    review_texts = list(profile["review_texts"])
    review_ids = []
    for index in range(1, profile["reviews_count"] + 1):
        if profile["reviews_strategy"] == "round_robin":
            product = products[(index - 1) % len(products)]
        else:
            product = rng.choice(products)
        published = now - timedelta(days=rng.randint(0, review_window_days), hours=rng.randint(0, 23))
        rating = rng.choice([5, 5, 5, 4, 4, 3, 2, 1])
        text = rng.choice(review_texts)
        status = rng.choice(["NEW", "VIEWED", "PROCESSED"])
        review_id = f"RV-{profile['review_id_base'] + index}"
        review_ids.append(review_id)
        payload = {
            "id": review_id,
            "is_rating_participant": True,
            "order_status": "DELIVERED",
            "photos_amount": rng.choice([0, 0, 0, 1, 2]),
            "published_at": iso(published),
            "rating": rating,
            "sku": product["sku"],
            "status": status,
            "text": text,
            "videos_amount": rng.choice([0, 0, 1]),
            "comments_amount": 0,
        }
        conn.execute(
            """
            INSERT INTO reviews (review_id, sku, rating, published_at, status, payload_json)
            VALUES (?, ?, ?, ?, ?, ?)
            """,
            (review_id, product["sku"], rating, payload["published_at"], status, json.dumps(payload, ensure_ascii=False)),
        )
        if rng.random() < 0.36:
            comment_id = f"RC-{profile['review_id_base'] + index}"
            comment_at = published + timedelta(days=1, hours=2)
            comment_payload = {
                "id": comment_id,
                "deviation_reason": "",
                "dislikes_amount": 0,
                "is_official": False,
                "is_owner": True,
                "is_published": True,
                "is_rejected": False,
                "likes_amount": 0,
                "parent_comment_id": "",
                "published_at": iso(comment_at),
                "text": "Спасибо за отзыв! Надеемся, что товар радует каждый день.",
            }
            conn.execute(
                """
                INSERT INTO review_comments (comment_id, review_id, published_at, is_owner, payload_json)
                VALUES (?, ?, ?, ?, ?)
                """,
                (comment_id, review_id, comment_payload["published_at"], 1, json.dumps(comment_payload, ensure_ascii=False)),
            )

    # Campaigns and daily statistics.
    campaign_defs = [
        {
            "id": profile["campaign_ids"][0],
            "title": f"{profile['campaign_prefix']} · Поиск и рекомендации",
            "paymentType": "CPC",
            "state": "CAMPAIGN_STATE_RUNNING",
            "advObjectType": "SKU",
            "payment_type": "CPC",
            "fromDate": iso(now - timedelta(days=campaign_from_offsets[0])),
            "toDate": iso(now + timedelta(days=90)),
            "budget": "5000000000",
            "dailyBudget": "300000000",
            "weeklyBudget": "2100000000",
            "placement": "PLACEMENT_SEARCH_AND_CATEGORY",
            "productAutopilotStrategy": "MAX_CLICKS",
            "base": CAMPAIGN_BASE_STATS[0],
        },
        {
            "id": profile["campaign_ids"][1],
            "title": f"{profile['campaign_prefix']} · Оплата за заказ",
            "paymentType": "CPO",
            "state": "CAMPAIGN_STATE_RUNNING",
            "advObjectType": "SEARCH_PROMO",
            "payment_type": "CPO",
            "fromDate": iso(now - timedelta(days=campaign_from_offsets[1])),
            "toDate": iso(now + timedelta(days=90)),
            "budget": "3000000000",
            "dailyBudget": "200000000",
            "weeklyBudget": "1400000000",
            "placement": "PLACEMENT_SEARCH_AND_CATEGORY",
            "productAutopilotStrategy": "NO_AUTO_STRATEGY",
            "base": CAMPAIGN_BASE_STATS[1],
        },
        {
            "id": profile["campaign_ids"][2],
            "title": f"{profile['campaign_prefix']} · Баннер",
            "paymentType": "CPM",
            "state": "CAMPAIGN_STATE_INACTIVE",
            "advObjectType": "BANNER",
            "payment_type": "CPM",
            "fromDate": iso(now - timedelta(days=campaign_from_offsets[2])),
            "toDate": iso(now + timedelta(days=30)),
            "budget": "1000000000",
            "dailyBudget": "100000000",
            "weeklyBudget": "700000000",
            "placement": "PLACEMENT_TILE_MAIN",
            "productAutopilotStrategy": "NO_AUTO_STRATEGY",
            "base": CAMPAIGN_BASE_STATS[2],
        },
        {
            "id": profile["campaign_ids"][3],
            "title": f"{profile['campaign_prefix']} · Видеобаннер",
            "paymentType": "CPM",
            "state": "CAMPAIGN_STATE_STOPPED",
            "advObjectType": "VIDEO_BANNER",
            "payment_type": "CPM",
            "fromDate": iso(now - timedelta(days=campaign_from_offsets[3])),
            "toDate": iso(now + timedelta(days=30)),
            "budget": "800000000",
            "dailyBudget": "80000000",
            "weeklyBudget": "560000000",
            "placement": "PLACEMENT_TILE_MAIN",
            "productAutopilotStrategy": "NO_AUTO_STRATEGY",
            "base": CAMPAIGN_BASE_STATS[3],
        },
    ]
    for definition in campaign_defs:
        payload = {
            "id": definition["id"],
            "paymentType": definition["paymentType"],
            "title": definition["title"],
            "state": definition["state"],
            "advObjectType": definition["advObjectType"],
            "fromDate": definition["fromDate"],
            "toDate": definition["toDate"],
            "autostopStatus": "AUTOSTOP_STATUS_NONE",
            "isAutocreated": False,
            "budget": definition["budget"],
            "dailyBudget": definition["dailyBudget"],
            "weeklyBudget": definition["weeklyBudget"],
            "placement": definition["placement"],
            "productAutopilotStrategy": definition["productAutopilotStrategy"],
            "createdAt": definition["fromDate"],
            "updatedAt": iso(now),
            "productCampaignMode": "PRODUCT_CAMPAIGN_MODE_AUTO",
        }
        conn.execute(
            """
            INSERT INTO campaigns
                (campaign_id, title, payment_type, state, adv_object_type, from_date, to_date, payload_json)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            """,
            (
                payload["id"],
                payload["title"],
                payload["paymentType"],
                payload["state"],
                payload["advObjectType"],
                payload["fromDate"],
                payload["toDate"],
                json.dumps(payload, ensure_ascii=False),
            ),
        )
        for day_offset in range(campaign_history_days, -1, -1):
            stat_day = now - timedelta(days=day_offset)
            factor = 0.5 + (0.5 * rng.random())
            base = definition["base"]
            impressions = max(0, int(round(base["impressions"] * factor)))
            clicks = max(0, int(round(base["clicks"] * factor)))
            spend = round(base["spend"] * factor, 2)
            orders = max(0, int(round(base["orders"] * factor)))
            revenue = round(base["revenue"] * factor, 2)
            if definition["advObjectType"] == "SEARCH_PROMO":
                impressions = max(0, int(round(impressions * 0.35)))
                clicks = max(0, int(round(clicks * 0.35)))
            conn.execute(
                """
                INSERT OR REPLACE INTO campaign_stats
                    (campaign_id, date, impressions, clicks, spend, orders, revenue)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                """,
                (definition["id"], day(stat_day), impressions, clicks, spend, orders, revenue),
            )
        product_limit = (
            profile["campaign_object_sku_count"]
            if definition["advObjectType"] == "SKU"
            else profile["campaign_object_banner_count"]
        )
        for product in products[:product_limit]:
            object_id = str(product["sku"]) if definition["advObjectType"] == "SKU" else f"banner-{product['product_id']}"
            conn.execute(
                """
                INSERT OR REPLACE INTO campaign_objects
                    (campaign_id, sku, product_id, offer_id, object_id, name)
                VALUES (?, ?, ?, ?, ?, ?)
                """,
                (
                    definition["id"],
                    product["sku"],
                    product["product_id"],
                    product["offer_id"],
                    object_id,
                    product["name"],
                ),
            )

    conn.commit()


def _parse_utc(value: str) -> datetime:
    parsed = datetime.fromisoformat(value.replace("Z", "+00:00"))

    if parsed.tzinfo is None:
        parsed = parsed.replace(tzinfo=timezone.utc)

    return parsed.astimezone(timezone.utc)


def _profile_for_connection(conn: sqlite3.Connection) -> dict[str, Any] | None:
    store = get_store(conn)

    if store is None:
        return None

    for profile in STORE_PROFILES:
        if str(profile["client_id"]) == str(store["client_id"]):
            return profile

    return None


def extend_activity(
    conn: sqlite3.Connection,
    profile: dict[str, Any] | None = None,
    now: datetime | None = None,
) -> dict[str, Any]:
    """Add missing daily activity without touching products or reviews.

    The seed generator is date-driven: a database seeded on 28 December stops
    there. This function appends postings, their finance accruals and campaign
    statistics for every missing day up to ``now``. Existing rows are never
    replaced and the product catalogue is left untouched.
    """
    profile = profile or _profile_for_connection(conn)
    now = now or utcnow()
    now = now.replace(tzinfo=timezone.utc) if now.tzinfo is None else now.astimezone(timezone.utc)
    result: dict[str, Any] = {
        "postings": 0,
        "finance_accruals": 0,
        "campaign_stats": 0,
        "days": [],
    }

    if profile is None:
        return result

    today = now.date()
    latest_posting = conn.execute("SELECT MAX(in_process_at) FROM postings").fetchone()[0]
    latest_stats = conn.execute("SELECT MAX(date) FROM campaign_stats").fetchone()[0]
    postings_current = (
        latest_posting is not None
        and _parse_utc(str(latest_posting)).date() >= today
    )
    stats_current = (
        latest_stats is not None
        and datetime.fromisoformat(str(latest_stats)).date() >= today
    )

    if postings_current and stats_current:
        return result

    conn.execute("BEGIN IMMEDIATE")

    try:
        latest_posting = conn.execute("SELECT MAX(in_process_at), MAX(order_id) FROM postings").fetchone()

        if latest_posting is None or latest_posting[0] is None:
            conn.commit()

            return result

        products = profile["products"]
        client_id = profile["client_id"]
        order_index = int(latest_posting[1]) - 700000
        last_day = _parse_utc(str(latest_posting[0])).date()
        new_postings: list[dict[str, Any]] = []
        day = last_day + timedelta(days=1)

        while day <= today:
            day_start = datetime(day.year, day.month, day.day, tzinfo=timezone.utc)
            day_end = min(day_start + timedelta(days=1), now)
            day_seconds = max(1, int((day_end - day_start).total_seconds()))
            order_seconds = max(1, day_seconds - 6000) if day_seconds > 7200 else max(1, day_seconds // 2)
            days_ago = (today - day).days
            rng = random.Random(f"{profile.get('key', profile['seed'])}:{profile['seed']}:{day.isoformat()}")

            for _day_order in range(rng.randint(profile["orders_min"], profile["orders_max"])):
                order_index += 1
                order_time = day_start + timedelta(seconds=rng.randrange(order_seconds))
                scheme = "fbs" if rng.random() < 0.68 else "fbo"
                status = _status_for_age(rng, days_ago)
                item_count = 1 if rng.random() < 0.68 else (2 if rng.random() < 0.85 else 3)
                products_for_order = rng.sample(products, item_count)
                items = [{"product": product, "quantity": rng.choice([1, 1, 1, 2])} for product in products_for_order]
                groups = [items]

                if order_index % 37 == 0 and len(items) > 1:
                    groups = [[items[0]], items[1:]]

                for group_index, group in enumerate(groups, start=1):
                    payload = _make_posting(
                        rng,
                        now,
                        order_index,
                        group,
                        scheme,
                        group_index,
                        status,
                        order_time,
                        client_id,
                    )
                    conn.execute(
                        """
                        INSERT INTO postings
                            (posting_number, order_number, order_id, scheme, status, created_at, in_process_at,
                             shipment_date, delivery_date, updated_at, payload_json)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        """,
                        (
                            payload["posting_number"],
                            payload["order_number"],
                            payload["order_id"],
                            scheme,
                            status,
                            payload.get("created_at") or payload["in_process_at"],
                            payload["in_process_at"],
                            payload.get("shipment_date"),
                            payload.get("delivery_date"),
                            payload["in_process_at"],
                            json.dumps(payload, ensure_ascii=False),
                        ),
                    )
                    new_postings.append(payload)
                    result["postings"] += 1

            result["days"].append(day.isoformat())
            day += timedelta(days=1)

        if new_postings:
            accrual_id = int(conn.execute("SELECT COALESCE(MAX(accrual_id), 100000) FROM finance_accruals").fetchone()[0])
            product_by_sku = {product["sku"]: product for product in products}

            for posting in new_postings:
                if posting["status"] == "cancelled":
                    continue

                accrual_day = posting["in_process_at"][:10]

                for item in posting["financial_data"]["products"]:
                    sku = item["product_id"]
                    product = product_by_sku.get(sku, products[0])
                    quantity = int(item["quantity"])
                    amount = round(float(item["price"]) * quantity, 2)
                    logistics = -round((80.0 if posting["delivery_schema"] == "FBS" else 95.0) * quantity, 2)
                    rows = [
                        (1, "POSTING", amount),
                        (2, "POSTING", -round(amount * 0.15, 2)),
                        (3, "POSTING", logistics),
                        (4, "POSTING", -round(amount * 0.01, 2)),
                        (9, "POSTING", -round(amount * 0.015, 2)),
                    ]

                    for type_id, category, row_amount in rows:
                        accrual_id += 1
                        conn.execute(
                            """
                            INSERT INTO finance_accruals
                                (accrual_id, accrual_date, posting_number, unit_number, type_id, accrual_category,
                                 sku, quantity, seller_price, amount, currency)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            """,
                            (
                                accrual_id,
                                accrual_day,
                                posting["posting_number"],
                                posting["posting_number"],
                                type_id,
                                category,
                                sku,
                                quantity,
                                product["price"],
                                row_amount,
                                CURRENCY,
                            ),
                        )
                        result["finance_accruals"] += 1

        campaigns = {
            str(row["campaign_id"]): str(row["adv_object_type"])
            for row in conn.execute("SELECT campaign_id, adv_object_type FROM campaigns").fetchall()
        }

        for index, campaign_id in enumerate(profile["campaign_ids"]):
            if campaign_id not in campaigns:
                continue

            latest_stats = conn.execute(
                "SELECT MAX(date) FROM campaign_stats WHERE campaign_id = ?",
                (campaign_id,),
            ).fetchone()
            last_stats_day = latest_stats[0] if latest_stats else None
            stat_day = (
                datetime.fromisoformat(str(last_stats_day)).date() + timedelta(days=1)
                if last_stats_day
                else now.date()
            )
            base = CAMPAIGN_BASE_STATS[index]

            while stat_day <= today:
                rng = random.Random(f"{profile.get('key', profile['seed'])}:{campaign_id}:{stat_day.isoformat()}")
                factor = 0.5 + (0.5 * rng.random())
                impressions = max(0, int(round(base["impressions"] * factor)))
                clicks = max(0, int(round(base["clicks"] * factor)))
                spend = round(base["spend"] * factor, 2)
                orders = max(0, int(round(base["orders"] * factor)))
                revenue = round(base["revenue"] * factor, 2)

                if campaigns[campaign_id] == "SEARCH_PROMO":
                    impressions = max(0, int(round(impressions * 0.35)))
                    clicks = max(0, int(round(clicks * 0.35)))

                conn.execute(
                    """
                    INSERT OR REPLACE INTO campaign_stats
                        (campaign_id, date, impressions, clicks, spend, orders, revenue)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                    """,
                    (campaign_id, stat_day.isoformat(), impressions, clicks, spend, orders, revenue),
                )
                result["campaign_stats"] += 1
                stat_day += timedelta(days=1)

        if result["postings"] or result["finance_accruals"] or result["campaign_stats"]:
            conn.execute("UPDATE store SET updated_at = ? WHERE id = 1", (iso(now),))

        conn.commit()
    except Exception:
        conn.rollback()
        raise

    return result


def store_db_paths(path: str | Path = DEFAULT_DB_PATH) -> list[Path]:
    base = Path(path)

    return [
        base.with_name(f"{base.stem}{profile.get('db_suffix', '')}{base.suffix}")
        for profile in STORE_PROFILES
    ]


def _ensure_profile_database(path: Path, profile: dict[str, Any]) -> None:
    if not path.exists() or path.stat().st_size == 0:
        seed_database(path, force=True, profile=profile)
        return
    conn = connect(path)
    needs_seed = False
    try:
        table = conn.execute(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'store'"
        ).fetchone()
        count = conn.execute("SELECT COUNT(*) FROM store").fetchone()[0] if table else 0
        needs_seed = not table or count == 0
    finally:
        conn.close()
    if needs_seed:
        seed_database(path, force=True, profile=profile)


def ensure_database(path: str | Path = DEFAULT_DB_PATH) -> None:
    for store_path, profile in zip(store_db_paths(path), STORE_PROFILES, strict=True):
        _ensure_profile_database(store_path, profile)


def seed_database(
    path: str | Path = DEFAULT_DB_PATH,
    force: bool = True,
    profile: dict[str, Any] | None = None,
) -> None:
    profile = profile or STORE_PROFILES[0]
    path = Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    if force and path.exists():
        path.unlink()
    conn = connect(path)
    try:
        _init_schema(conn)
        _seed(conn, profile)
    finally:
        conn.close()


def seed_all_databases(
    path: str | Path = DEFAULT_DB_PATH,
    force: bool = True,
) -> None:
    for store_path, profile in zip(store_db_paths(path), STORE_PROFILES, strict=True):
        seed_database(store_path, force=force, profile=profile)


def reset_database(path: str | Path = DEFAULT_DB_PATH) -> None:
    seed_all_databases(path, force=True)


def extend_all_databases(
    path: str | Path = DEFAULT_DB_PATH,
    now: datetime | None = None,
) -> dict[str, dict[str, Any]]:
    results: dict[str, dict[str, Any]] = {}

    for store_path, profile in zip(store_db_paths(path), STORE_PROFILES, strict=True):
        conn = connect(store_path)
        try:
            results[store_path.name] = extend_activity(conn, profile, now)
        finally:
            conn.close()

    return results


def get_store(conn: sqlite3.Connection) -> sqlite3.Row | None:
    return conn.execute("SELECT * FROM store WHERE id = 1").fetchone()


if __name__ == "__main__":
    ensure_database()
    print(f"Mock Ozon database ready at {DEFAULT_DB_PATH}")
