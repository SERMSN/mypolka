from __future__ import annotations

import argparse
from pathlib import Path

import db


def main() -> None:
    parser = argparse.ArgumentParser(description="Initialize or reset the mock Wildberries test database.")
    parser.add_argument("--db", default=str(db.DEFAULT_DB_PATH), help="SQLite database path")
    parser.add_argument("--reset", action="store_true", help="Delete and recreate the test database")
    parser.add_argument("--show-tokens", action="store_true", help="Print the seeded WB JWT tokens")
    args = parser.parse_args()

    path = Path(args.db)
    if args.reset:
        db.reset_database(path)
        print(f"Mock Wildberries database reset: {path}")
    else:
        db.ensure_database(path)
        print(f"Mock Wildberries database ready: {path}")

    if args.show_tokens:
        db.print_tokens(path)


if __name__ == "__main__":
    main()
