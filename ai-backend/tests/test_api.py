from io import BytesIO

import pytest
from PIL import Image

from app.main import create_app
from conftest import upload


def test_startup_and_health(client, app):
    factory = app.extensions["model_manager"].session_factory
    assert client.get("/").json["status"] == "running"
    listed = client.get("/api/v1/models").json
    assert listed["default_model"] == "u2netp"
    assert "u2netp" in {model["name"] for model in listed["models"]}
    factory.assert_not_called()

    assert client.get("/api/v1/health").json == {
        "status": "healthy", "model": "u2netp", "device": "CPU",
    }
    assert client.get("/api/v1/health").status_code == 200
    factory.assert_called_once_with("u2netp", providers=["CPUExecutionProvider"])


def test_warm_health_and_auth_work_while_inference_is_busy(client, app):
    assert client.get("/api/v1/health").status_code == 200
    app.config["RATE_LIMIT_PER_MINUTE"] = 1
    with app.extensions["processing_admission"]:
        assert client.get("/api/v1/health").status_code == 200
        assert client.get("/api/v1/auth").status_code == 401
        for _ in range(2):
            assert client.get("/api/v1/auth", headers={"X-API-Key": "test-only-key"}).status_code == 204


def test_unavailable_model(client, app, submit):
    app.extensions["model_manager"].session_factory.side_effect = RuntimeError("private/model/path")
    health = client.get("/api/v1/health")
    assert health.status_code == 503
    assert health.json["status"] == "unhealthy"
    response = submit()
    assert response.status_code == 503
    assert "private/model/path" not in response.get_data(as_text=True)


@pytest.mark.parametrize(("image", "status", "code"), [
    (None, 400, "MISSING_IMAGE"),
    ("invalid", 400, "INVALID_IMAGE"),
    ("unsupported", 415, "UNSUPPORTED_IMAGE"),
    ("pixels", 413, "IMAGE_TOO_LARGE"),
])
def test_upload_validation(submit, image, status, code):
    files = {
        "invalid": (BytesIO(b"invalid"), "upload.png"),
        "unsupported": upload(fmt="GIF"),
        "pixels": upload(size=(101, 100)),
    }
    response = submit(files.get(image))
    assert response.status_code == status
    assert response.json["error"]["code"] == code


@pytest.mark.parametrize("params", [
    {"format": "TIFF"}, {"background": "red"}, {"background": "transparent"},
    {"background": "tranſparent", "format": "PNG"},
    {"model": "../model"}, {"width": "0"}, {"height": "10000000000"},
    {"quality": "101"}, {"center_subject": "maybe"}, {"padding": "16", "width": "32"},
    {"width": "200", "height": "100"}, {"compression": "10"},
])
def test_invalid_parameters(submit, params):
    response = submit(**params)
    assert response.status_code == 422
    assert response.json["error"]["code"] == "INVALID_PARAMETERS"


def test_byte_limit_and_busy(app, submit):
    app.config["MAX_UPLOAD_BYTES"] = 10
    assert submit().status_code == 413
    admission = app.extensions["processing_admission"]
    with admission:
        response = submit()
    assert response.status_code == 429
    assert response.headers["Retry-After"] == "5"


def test_body_limit(app, submit):
    app.config["MAX_CONTENT_LENGTH"] = 128
    response = submit()
    assert response.status_code == 413
    assert response.json["error"]["code"] == "IMAGE_TOO_LARGE"


def test_cache_eviction(app):
    manager = app.extensions["model_manager"]
    assert manager.get("birefnet-general-lite") is manager.get("birefnet-general-lite")
    manager.get("u2net")
    assert list(manager.sessions) == ["u2net"]
    assert manager.session_factory.call_count == 2



def test_pillow_decompression_bomb_warning(submit, monkeypatch):
    image = upload(size=(32, 24))
    monkeypatch.setattr(Image, "MAX_IMAGE_PIXELS", 500)
    response = submit(image)
    assert response.status_code == 413
    assert response.json["error"]["code"] == "IMAGE_TOO_LARGE"



def test_production_disables_debug(monkeypatch):
    monkeypatch.setenv("FLASK_DEBUG", "1")
    assert create_app({"APP_ENV": "production", "BG_API_KEY": "unit-test-key"}).debug is False


def test_production_rejects_placeholder_key():
    with pytest.raises(RuntimeError):
        create_app({"APP_ENV": "production", "BG_API_KEY": "replace_with_secure_key"})
