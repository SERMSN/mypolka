from __future__ import annotations

import argparse
from pathlib import Path

import db


def main() -> None:
    parser = argparse.ArgumentParser(description="Initialize or reset the mock Ozon test databases.")
    parser.add_argument("--db", default=str(db.DEFAULT_DB_PATH), help="SQLite database path")
    parser.add_argument("--reset", action="store_true", help="Delete and recreate the test database")
    args = parser.parse_args()

    path = Path(args.db)
    if args.reset:
        db.reset_database(path)
        for store_path in db.store_db_paths(path):
            print(f"Mock Ozon database reset: {store_path}")
    else:
        db.ensure_database(path)
        for store_path in db.store_db_paths(path):
            print(f"Mock Ozon database ready: {store_path}")


if __name__ == "__main__":
    main()
