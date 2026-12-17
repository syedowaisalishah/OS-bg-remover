from time import perf_counter

from flask import Blueprint, Response, current_app, g, request

from app.middleware.authentication import require_api_key
from app.utils.responses import APIError
from app.utils.validators import OUTPUT_FORMATS, parse_options

bp = Blueprint("images", __name__)


@bp.post("/api/v1/remove-background")
@require_api_key
def remove_background():
    started = perf_counter()
    if request.mimetype != "multipart/form-data":
        raise APIError(415, "UNSUPPORTED_MEDIA_TYPE", "Use multipart/form-data.")

    admission = current_app.extensions["processing_admission"]
    if not admission.acquire(blocking=False):
        raise APIError(429, "PROCESSING_BUSY", "Processing capacity is full. Try again shortly.")

    try:
        upload = request.files.get("image")
        if upload is None:
            raise APIError(400, "MISSING_IMAGE", "The image field is required.")
        upload.stream.seek(0, 2)
        length = upload.stream.tell()
        upload.stream.seek(0)
        if length > current_app.config["MAX_UPLOAD_BYTES"]:
            raise APIError(413, "IMAGE_TOO_LARGE", "The upload exceeds the file size limit.")

        options = parse_options(request.form, current_app.config)
        output = current_app.extensions["background_remover"].remove_background(upload.stream, options)
        current_app.logger.info(
            "processed key_id=%s bytes=%s model=%s ms=%.0f",
            getattr(g, "osbg_key_id", ""),
            length,
            options.model,
            (perf_counter() - started) * 1000,
        )
        mime, extension = OUTPUT_FORMATS[options.output_format]
        return Response(
            output,
            mimetype=mime,
            headers={
                "Content-Disposition": f'attachment; filename="background-removed.{extension}"',
                "X-Processing-Duration-Ms": f"{(perf_counter() - started) * 1000:.2f}",
                "Cache-Control": "no-store",
            },
        )
    finally:
        admission.release()
