from math import ceil
from threading import Lock
from time import monotonic


class SlidingLimiter:
    def __init__(self):
        self.events = {}
        self.lock = Lock()

    def admit(self, key: str, limit: int, window: int = 60) -> int:
        """Return zero when admitted, or the time before the next available slot."""
        if limit < 1:
            return window
        with self.lock:
            now = monotonic()
            bucket = [stamp for stamp in self.events.get(key, []) if now - stamp < window]
            if len(bucket) >= limit:
                self.events[key] = bucket
                return max(1, ceil(window - (now - bucket[-limit])))
            bucket.append(now)
            self.events[key] = bucket
            return 0
