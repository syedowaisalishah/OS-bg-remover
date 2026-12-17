"""Download and verify model weights into the shared rembg cache."""

import argparse

from app.config import settings
from app.services.model_manager import SESSION_CLASSES


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("models", nargs="*", metavar="MODEL")
    args = parser.parse_args()
    default = settings()["DEFAULT_MODEL"]
    for name in args.models or [default]:
        if name not in SESSION_CLASSES:
            parser.error(f"Unsupported model: {name}. Choose from {', '.join(SESSION_CLASSES)}.")
        SESSION_CLASSES[name].download_models()
        print(f"Model verified: {name}")


if __name__ == "__main__":
    main()
