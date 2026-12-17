import sys
from time import perf_counter

from app.config import BASE_DIR, settings
from app.services.background_remover import BackgroundRemover
from app.services.model_manager import ModelManager, ModelUnavailable
from app.utils.responses import APIError


def main():
    source = BASE_DIR / "uploads/input.jpg"
    destination = BASE_DIR / "outputs/result.jpg"
    if not source.is_file():
        print(f"Place a JPEG at {source} and rerun python test.py.", file=sys.stderr)
        return 1

    config = settings()
    try:
        if source.stat().st_size > config["MAX_UPLOAD_BYTES"]:
            print("The input exceeds MAX_UPLOAD_MB.", file=sys.stderr)
            return 1
        started = perf_counter()
        service = BackgroundRemover(ModelManager(), config["MAX_IMAGE_PIXELS"])
        with source.open("rb") as image:
            result = service.process(image)
        destination.parent.mkdir(exist_ok=True)
        destination.write_bytes(result.data)
    except (APIError, ModelUnavailable, OSError) as error:
        print(f"Image processing failed: {error}", file=sys.stderr)
        return 1

    print(f"Saved {destination}")
    print(f"Processing duration: {perf_counter() - started:.2f} seconds")
    print(f"Original dimensions: {result.original_size[0]} x {result.original_size[1]}")
    print(f"Output dimensions: {result.output_size[0]} x {result.output_size[1]}")
    print(f"Output size: {len(result.data):,} bytes")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
