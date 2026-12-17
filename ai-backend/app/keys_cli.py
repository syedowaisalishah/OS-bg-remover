"""Administrator commands for per-website API keys. There is no HTTP route for this."""

import argparse
import json
import sys

from app.config import settings
from app.services.key_store import KeyStore


def store_from_settings() -> KeyStore:
    path = settings().get("API_KEYS_FILE", "")
    if not path:
        raise SystemExit("Set API_KEYS_FILE to a private path before managing keys.")
    return KeyStore(path)


def main(argv=None) -> int:
    parser = argparse.ArgumentParser(description="Manage OS Background Remover website API keys.")
    commands = parser.add_subparsers(dest="command", required=True)
    create = commands.add_parser("create-key")
    create.add_argument("--label", required=True)
    create.add_argument("--rate-limit", type=int, default=0)
    commands.add_parser("list-keys")
    for name in ("disable-key", "enable-key", "rotate-key", "revoke-key", "show-usage"):
        item = commands.add_parser(name)
        item.add_argument("--id", required=True)
    args = parser.parse_args(argv)
    store = store_from_settings()
    if args.command == "create-key":
        key_id, token = store.create(args.label, args.rate_limit)
        print(json.dumps({"id": key_id, "api_key": token}))
        return 0
    if args.command == "list-keys":
        print(json.dumps(store.list_public(), indent=2))
        return 0
    if args.command == "show-usage":
        rows = [row for row in store.list_public() if row["id"] == args.id]
        if not rows:
            raise SystemExit(f"Unknown key id {args.id}")
        print(json.dumps(rows[0], indent=2))
        return 0
    if args.command == "rotate-key":
        print(json.dumps({"id": args.id, "api_key": store.rotate(args.id)}))
        return 0
    status = {"disable-key": "disabled", "enable-key": "active", "revoke-key": "revoked"}[args.command]
    try:
        store.set_status(args.id, status)
    except KeyError:
        raise SystemExit(f"Unknown key id {args.id}") from None
    print(json.dumps({"id": args.id, "status": status}))
    return 0


if __name__ == "__main__":
    sys.exit(main())
