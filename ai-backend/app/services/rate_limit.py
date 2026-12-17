from threading import Lock
from time import monotonic


class SlidingLimiter:
    def __init__(self):
        self.events = {}
        self.lock = Lock()

    def allow(self, key: str, limit: int, window: int = 60) -> bool:
        if limit < 1:
            return False
        now = monotonic()
        with self.lock:
            bucket = [stamp for stamp in self.events.get(key, []) if now - stamp < window]
            if len(bucket) >= limit:
                self.events[key] = bucket
                return False
            bucket.append(now)
            self.events[key] = bucket
            return True
