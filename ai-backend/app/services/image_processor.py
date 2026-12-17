import warnings
from io import BytesIO
from struct import error as StructError

from PIL import Image, ImageOps, UnidentifiedImageError

from app.utils.responses import APIError
from app.utils.validators import invalid

INPUT_FORMATS = {"JPEG", "PNG", "WEBP"}


def decode_image(source, max_pixels):
    if isinstance(source, bytes):
        source = BytesIO(source)

    try:
        with warnings.catch_warnings():
            warnings.simplefilter("error", Image.DecompressionBombWarning)
            with Image.open(source) as header:
                if header.format not in INPUT_FORMATS:
                    raise APIError(415, "UNSUPPORTED_IMAGE", "Use a JPEG, PNG or WebP image.")
                if header.width * header.height > max_pixels:
                    raise APIError(413, "IMAGE_TOO_LARGE", "The image exceeds the pixel limit.")
                if getattr(header, "n_frames", 1) != 1:
                    raise APIError(415, "UNSUPPORTED_IMAGE", "Use a single-frame image.")
                header.verify()

            source.seek(0)
            with Image.open(source) as image:
                result = ImageOps.exif_transpose(image).convert("RGBA")
                result.info.clear()
                return result
    except (Image.DecompressionBombWarning, Image.DecompressionBombError) as exc:
        raise APIError(413, "IMAGE_TOO_LARGE", "The image exceeds the pixel limit.") from exc
    except (UnidentifiedImageError, OSError, ValueError, SyntaxError, OverflowError, EOFError, StructError) as exc:
        raise APIError(400, "INVALID_IMAGE", "The uploaded file is not a valid image.") from exc


def canvas_size(size, options, max_pixels):
    width, height = size
    padding = options.padding * 2
    target_width, target_height = options.width, options.height
    if target_width is None:
        target_width = width + padding
        if target_height is not None and options.maintain_aspect_ratio:
            target_width = max(1, round((target_height - padding) * width / height)) + padding
    if target_height is None:
        target_height = height + padding
        if options.width is not None and options.maintain_aspect_ratio:
            target_height = max(1, round((target_width - padding) * height / width)) + padding

    if min(target_width, target_height) <= padding:
        raise invalid("Padding must leave room for the image.")
    if target_width * target_height > max_pixels:
        raise invalid("The output exceeds the pixel limit.")
    if options.output_format == "WEBP" and max(target_width, target_height) > 16383:
        raise invalid("WebP output dimensions must not exceed 16383 pixels per side.")
    if options.output_format == "JPEG" and max(target_width, target_height) > 65500:
        raise invalid("JPEG output dimensions must not exceed 65500 pixels per side.")
    return target_width, target_height


def render(cutout, size, options):
    inner_width = size[0] - options.padding * 2
    inner_height = size[1] - options.padding * 2
    if options.center_subject and (bounds := cutout.getbbox()):
        cutout = cutout.crop(bounds)

    if options.width or options.height:
        scale = min(inner_width / cutout.width, inner_height / cutout.height)
        fitted = (max(1, round(cutout.width * scale)), max(1, round(cutout.height * scale)))
        if fitted != cutout.size:
            cutout = cutout.resize(fitted, Image.Resampling.LANCZOS)

    offset = ((size[0] - cutout.width) // 2, (size[1] - cutout.height) // 2)
    color = (0, 0, 0, 0) if options.background == "transparent" else options.background
    canvas = Image.new("RGBA", size, color)
    canvas.alpha_composite(cutout, offset)
    if options.output_format == "JPEG":
        canvas = canvas.convert("RGB")

    save_options = {"quality": options.quality}
    if options.compression is not None:
        if options.output_format == "PNG":
            save_options["compress_level"] = options.compression
        elif options.output_format == "WEBP":
            save_options["method"] = round(options.compression * 6 / 9)
        else:
            save_options["optimize"] = bool(options.compression)
    with BytesIO() as output:
        canvas.save(output, format=options.output_format, **save_options)
        return output.getvalue()
