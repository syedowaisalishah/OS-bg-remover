"""Hashed per-website API keys. The plaintext key is shown only when it is created or rotated."""

import json
import os
import secrets
from datetime import datetime, timezone
from hashlib import sha256
from hmac import compare_digest
from pathlib import Path
from threading import Lock

PLACEHOLDER = "replace_with_secure_key"


def digest(value: str) -> str:
    return sha256(value.encode("utf-8")).hexdigest()


def _now() -> str:
    return datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")


class KeyStore:
    def __init__(self, path):
        self.path = Path(path)
        self.lock = Lock()

    def _read(self) -> dict:
        if not self.path.is_file():
            return {"keys": []}
        data = json.loads(self.path.read_text())
        data.setdefault("keys", [])
        return data

    def _write(self, data: dict) -> None:
        self.path.parent.mkdir(parents=True, exist_ok=True)
        temporary = self.path.with_suffix(".tmp")
        temporary.write_text(json.dumps(data, indent=2) + "\n")
        os.chmod(temporary, 0o600)
        temporary.replace(self.path)
        os.chmod(self.path, 0o600)

    def authenticate(self, supplied: str):
        supplied = supplied.strip()
        if not supplied or supplied == PLACEHOLDER:
            return None
        supplied_digest = digest(supplied)
        with self.lock:
            data = self._read()
            matched = None
            for record in data["keys"]:
                stored = record.get("hash", "")
                if stored and compare_digest(stored, supplied_digest):
                    matched = record
            if not matched or matched.get("status") != "active":
                return None
            matched["last_used_at"] = _now()
            matched["requests"] = int(matched.get("requests", 0)) + 1
            self._write(data)
            return {
                "id": matched["id"],
                "label": matched.get("label", ""),
                "rate_limit_per_minute": int(matched.get("rate_limit_per_minute", 0)),
            }

    def create(self, label: str, rate_limit: int) -> tuple[str, str]:
        token = secrets.token_urlsafe(32)
        record = {
            "id": secrets.token_hex(4),
            "label": label,
            "hash": digest(token),
            "status": "active",
            "created_at": _now(),
            "last_used_at": None,
            "rate_limit_per_minute": rate_limit,
            "requests": 0,
        }
        with self.lock:
            data = self._read()
            data["keys"].append(record)
            self._write(data)
        return record["id"], token

    def list_public(self) -> list:
        with self.lock:
            rows = []
            for record in self._read()["keys"]:
                rows.append({
                    "id": record["id"],
                    "label": record.get("label", ""),
                    "status": record.get("status", ""),
                    "created_at": record.get("created_at"),
                    "last_used_at": record.get("last_used_at"),
                    "rate_limit_per_minute": record.get("rate_limit_per_minute"),
                    "requests": record.get("requests", 0),
                })
            return rows

    def set_status(self, key_id: str, status: str) -> None:
        with self.lock:
            data = self._read()
            record = self._find(data, key_id)
            record["status"] = status
            if status == "revoked":
                record["hash"] = ""
            self._write(data)

    def rotate(self, key_id: str) -> str:
        token = secrets.token_urlsafe(32)
        with self.lock:
            data = self._read()
            record = self._find(data, key_id)
            if record.get("status") == "revoked":
                raise KeyError(key_id)
            record["hash"] = digest(token)
            record["status"] = "active"
            self._write(data)
        return token

    @staticmethod
    def _find(data: dict, key_id: str) -> dict:
        for record in data["keys"]:
            if record["id"] == key_id:
                return record
        raise KeyError(key_id)
