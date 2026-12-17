from threading import BoundedSemaphore

from flask import Flask
from werkzeug.exceptions import HTTPException

from app.config import settings
from app.routes import health, image_routes
from app.services.background_remover import BackgroundRemover
from app.services.model_manager import ModelManager, ModelUnavailable
from app.services.rate_limit import SlidingLimiter
from app.utils.responses import APIError, error_response
from app.utils.validators import parse_options


def create_app(overrides=None, *, model_manager=None, inference=None):
    app = Flask(__name__, static_folder=None)
    app.config.update(settings())
    if overrides:
        app.config.update(overrides)
    if app.config["APP_ENV"] == "production":
        app.debug = False
        key = app.config["BG_API_KEY"].strip()
        if (not key or key == "replace_with_secure_key") and not app.config.get("API_KEYS_FILE"):
            raise RuntimeError("Set BG_API_KEY or API_KEYS_FILE before starting with APP_ENV=production.")
    for name in ("MAX_CONCURRENT_REQUESTS", "MODEL_CACHE_SIZE", "MAX_UPLOAD_BYTES", "MAX_IMAGE_PIXELS"):
        if app.config[name] < 1:
            raise ValueError(f"{name} must be positive")
    parse_options({}, app.config)

    if model_manager is None:
        model_manager = ModelManager(app.config["MODEL_CACHE_SIZE"])
    arguments = {} if inference is None else {"inference": inference}
    app.extensions["model_manager"] = model_manager
    app.extensions["background_remover"] = BackgroundRemover(
        model_manager, app.config["MAX_IMAGE_PIXELS"], **arguments
    )
    app.extensions["processing_admission"] = BoundedSemaphore(app.config["MAX_CONCURRENT_REQUESTS"])
    app.extensions["rate_limiter"] = SlidingLimiter()
    app.register_blueprint(health.bp)
    app.register_blueprint(image_routes.bp)

    @app.after_request
    def set_response_headers(response):
        response.headers["X-Content-Type-Options"] = "nosniff"
        return response

    @app.errorhandler(APIError)
    def api_error(error):
        response, status = error_response(error.status, error.code, error.message)
        if status == 429:
            response.headers["Retry-After"] = str(error.retry_after)
        return response, status

    @app.errorhandler(ModelUnavailable)
    def model_error(error):
        app.logger.exception("Model initialization failed")
        return error_response(503, "MODEL_UNAVAILABLE", "The selected model is unavailable.")

    @app.errorhandler(HTTPException)
    def http_error(error):
        if error.code == 413:
            return error_response(413, "IMAGE_TOO_LARGE", "The request exceeds the upload limits.")
        response, status = error_response(error.code, error.name.upper().replace(" ", "_"), error.name)
        for name, value in error.get_headers():
            if name.lower() not in {"content-type", "content-length"}:
                response.headers.add(name, value)
        return response, status

    @app.errorhandler(Exception)
    def internal_error(error):
        app.logger.exception("Unhandled request error")
        return error_response(500, "INTERNAL_ERROR", "The request could not be completed.")

    return app
