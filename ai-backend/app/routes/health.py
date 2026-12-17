from flask import Blueprint, current_app, jsonify

from app.services.model_manager import MODELS, ModelUnavailable

bp = Blueprint("health", __name__)


@bp.get("/")
def index():
    config = current_app.config
    return jsonify(name=config["APP_NAME"], version=config["APP_VERSION"], status="running")


@bp.get("/api/v1/health")
def health():
    model = current_app.config["DEFAULT_MODEL"]
    admission = current_app.extensions["processing_admission"]
    if not admission.acquire(blocking=False):
        return jsonify(status="busy", model=model, device="CPU"), 503
    try:
        current_app.extensions["model_manager"].get(model)
    except ModelUnavailable:
        current_app.logger.exception("Default model initialization failed")
        return jsonify(status="unhealthy", model=model, device="CPU"), 503
    finally:
        admission.release()
    return jsonify(status="healthy", model=model, device="CPU")


@bp.get("/api/v1/models")
def models():
    return jsonify(
        default_model=current_app.config["DEFAULT_MODEL"],
        models=[{"name": name, "description": description} for name, description in MODELS.items()],
    )
