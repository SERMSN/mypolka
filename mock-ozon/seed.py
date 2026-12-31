from __future__ import annotations

import argparse
from pathlib import Path

import db


def main() -> None:
    parser = argparse.ArgumentParser(description="Initialize or reset the mock Ozon test databases.")
    parser.add_argument("--db", default=str(db.DEFAULT_DB_PATH), help="SQLite database path")
    parser.add_argument("--reset", action="store_true", help="Delete and recreate the test database")
    parser.add_argument(
        "--extend",
        action="store_true",
        help="Append missing daily postings/finance/ad statistics without resetting",
    )
    args = parser.parse_args()

    path = Path(args.db)
    if args.reset:
        db.reset_database(path)
        for store_path in db.store_db_paths(path):
            print(f"Mock Ozon database reset: {store_path}")
    elif args.extend:
        db.ensure_database(path)
        results = db.extend_all_databases(path)
        for store_path in db.store_db_paths(path):
            result = results.get(store_path.name, {})
            print(
                f"Mock Ozon activity extended: {store_path} "
                f"postings={result.get('postings', 0)} "
                f"finance={result.get('finance_accruals', 0)} "
                f"stats={result.get('campaign_stats', 0)}"
            )
    else:
        db.ensure_database(path)
        for store_path in db.store_db_paths(path):
            print(f"Mock Ozon database ready: {store_path}")


if __name__ == "__main__":
    main()
