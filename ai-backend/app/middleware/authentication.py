from functools import wraps
from hashlib import sha256
from hmac import compare_digest

from flask import current_app, g, request

from app.services.key_store import KeyStore
from app.utils.responses import APIError

PLACEHOLDER = "replace_with_secure_key"


def keys_match(expected: str, supplied: str) -> bool:
    expected = expected.strip()
    if not expected or expected == PLACEHOLDER:
        return False
    return compare_digest(sha256(expected.encode("utf-8")).digest(), sha256(supplied.encode("utf-8")).digest())


def identify(supplied: str):
    if keys_match(current_app.config["BG_API_KEY"], supplied):
        return {"id": "primary", "label": "environment", "rate_limit_per_minute": 0}
    path = current_app.config.get("API_KEYS_FILE") or ""
    if not path:
        return None
    return KeyStore(path).authenticate(supplied)


def require_api_key(view):
    @wraps(view)
    def wrapped(*args, **kwargs):
        identity = identify(request.headers.get("X-API-Key", ""))
        if identity is None:
            current_app.logger.info("authentication_failed")
            raise APIError(401, "UNAUTHORIZED", "A valid API key is required.")
        limit = int(identity["rate_limit_per_minute"] or current_app.config["RATE_LIMIT_PER_MINUTE"])
        retry_after = current_app.extensions["rate_limiter"].admit(identity["id"], limit)
        if retry_after:
            raise APIError(429, "RATE_LIMITED", "This website has reached its request limit.", retry_after=retry_after)
        g.osbg_key_id = identity["id"]
        return view(*args, **kwargs)

    return wrapped
