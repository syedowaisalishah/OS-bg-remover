import re
from dataclasses import dataclass

from app.services.model_manager import MODELS
from app.utils.responses import APIError

OUTPUT_FORMATS = {
    "JPEG": ("image/jpeg", "jpg"),
    "PNG": ("image/png", "png"),
    "WEBP": ("image/webp", "webp"),
}


def invalid(message):
    return APIError(422, "INVALID_PARAMETERS", message)


def integer(raw, name, minimum, maximum):
    if not re.fullmatch(r"[0-9]{1,10}", str(raw)):
        raise invalid(f"{name} must be an integer.")
    value = int(raw)
    if not minimum <= value <= maximum:
        raise invalid(f"{name} must be between {minimum} and {maximum}.")
    return value


def boolean(raw, name):
    value = str(raw).lower()
    if value not in ("true", "false", "1", "0"):
        raise invalid(f"{name} must be true or false.")
    return value in ("true", "1")


@dataclass(frozen=True)
class Options:
    background: str = "#FFFFFF"
    output_format: str = "JPEG"
    quality: int = 95
    model: str = "birefnet-general-lite"
    width: int | None = None
    height: int | None = None
    maintain_aspect_ratio: bool = True
    center_subject: bool = False
    padding: int = 0
    compression: int | None = None


def parse_options(form, config):
    background = form.get("background", config["DEFAULT_BACKGROUND"])
    if not re.fullmatch(r"#[0-9a-fA-F]{6}|transparent", background, re.IGNORECASE | re.ASCII):
        raise invalid("background must be a six-digit hex color or transparent.")
    if boolean(form.get("transparent", "false"), "transparent"):
        background = "transparent"
    background = background.lower()

    output_format = form.get("format", config["DEFAULT_OUTPUT_FORMAT"]).upper()
    if output_format == "JPG":
        output_format = "JPEG"
    if output_format not in OUTPUT_FORMATS:
        raise invalid("format must be JPEG, PNG or WebP.")
    if background == "transparent" and output_format == "JPEG":
        raise invalid("Use PNG or WebP for transparency.")

    model = form.get("model", config["DEFAULT_MODEL"])
    if model not in MODELS:
        raise invalid("Unsupported model. See /api/v1/models.")

    return Options(
        background=background,
        output_format=output_format,
        quality=integer(form.get("quality", config["DEFAULT_OUTPUT_QUALITY"]), "quality", 1, 100),
        model=model,
        width=integer(form["width"], "width", 1, 16383) if "width" in form else None,
        height=integer(form["height"], "height", 1, 16383) if "height" in form else None,
        maintain_aspect_ratio=boolean(form.get("maintain_aspect_ratio", "true"), "maintain_aspect_ratio"),
        center_subject=boolean(form.get("center_subject", "false"), "center_subject"),
        padding=integer(form.get("padding", "0"), "padding", 0, 8191),
        compression=integer(form["compression"], "compression", 0, 9) if "compression" in form else None,
    )
