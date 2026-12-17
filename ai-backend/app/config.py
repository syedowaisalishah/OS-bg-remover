import os
from pathlib import Path

from dotenv import load_dotenv

BASE_DIR = Path(__file__).resolve().parents[1]


def load_environment():
    load_dotenv(BASE_DIR / ".env")


def settings():
    load_environment()
    os.environ.setdefault("OMP_NUM_THREADS", "2")
    upload_bytes = int(os.getenv("MAX_UPLOAD_MB", "10")) * 1024**2
    return {
        "APP_NAME": os.getenv("APP_NAME", "OS Background Remover"),
        "APP_VERSION": os.getenv("APP_VERSION", "1.0.0"),
        "APP_ENV": os.getenv("APP_ENV", "development"),
        "APP_HOST": os.getenv("APP_HOST", "127.0.0.1"),
        "APP_PORT": int(os.getenv("APP_PORT", "5000")),
        "BG_API_KEY": os.getenv("BG_API_KEY", ""),
        "DEFAULT_MODEL": os.getenv("DEFAULT_MODEL", "birefnet-general-lite"),
        "MAX_UPLOAD_BYTES": upload_bytes,
        "MAX_CONTENT_LENGTH": upload_bytes + 64 * 1024,
        "MAX_FORM_MEMORY_SIZE": 256 * 1024,
        "MAX_FORM_PARTS": 24,
        "MAX_IMAGE_PIXELS": int(os.getenv("MAX_IMAGE_PIXELS", "25000000")),
        "DEFAULT_BACKGROUND": os.getenv("DEFAULT_BACKGROUND", "#FFFFFF"),
        "DEFAULT_OUTPUT_FORMAT": os.getenv("DEFAULT_OUTPUT_FORMAT", "JPEG"),
        "DEFAULT_OUTPUT_QUALITY": int(os.getenv("DEFAULT_OUTPUT_QUALITY", "95")),
        "MAX_CONCURRENT_REQUESTS": int(os.getenv("MAX_CONCURRENT_REQUESTS", "1")),
        "MODEL_CACHE_SIZE": int(os.getenv("MODEL_CACHE_SIZE", "1")),
        "API_KEYS_FILE": os.getenv("API_KEYS_FILE", ""),
        "RATE_LIMIT_PER_MINUTE": int(os.getenv("BG_RATE_LIMIT_PER_MINUTE", "30")),
    }
