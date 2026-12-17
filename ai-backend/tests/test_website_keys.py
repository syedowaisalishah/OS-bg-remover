from io import BytesIO
from unittest.mock import Mock

from PIL import Image

from app.main import create_app
from app.services.key_store import KeyStore
from app.services.model_manager import ModelManager


def _app(tmp_path, **overrides):
    factory = Mock(return_value=object())

    def inference(image, *, session, only_mask):
        mask = Image.new("L", image.size, 255)
        return mask

    config = {
        "TESTING": True,
        "BG_API_KEY": "test-only-key",
        "MAX_IMAGE_PIXELS": 10_000,
        "API_KEYS_FILE": str(tmp_path / "keys.json"),
        "RATE_LIMIT_PER_MINUTE": 30,
    }
    config.update(overrides)
    return create_app(config, model_manager=ModelManager(session_factory=factory), inference=inference)


def _image():
    data = BytesIO()
    Image.new("RGB", (16, 16), (20, 40, 60)).save(data, "JPEG")
    data.seek(0)
    return data


def test_website_key_is_accepted_and_listing_hides_it(tmp_path):
    store = KeyStore(tmp_path / "keys.json")
    key_id, token = store.create("Shop A", 0)
    client = _app(tmp_path).test_client()
    response = client.post(
        "/api/v1/remove-background",
        data={"image": (_image(), "photo.jpg")},
        headers={"X-API-Key": token},
        content_type="multipart/form-data",
    )
    assert response.status_code == 200
    listed = store.list_public()
    assert listed[0]["id"] == key_id
    assert listed[0]["requests"] == 1
    assert token not in str(listed)
    assert "hash" not in listed[0]


def test_disabled_and_unknown_keys_are_rejected(tmp_path):
    store = KeyStore(tmp_path / "keys.json")
    key_id, token = store.create("Shop B", 0)
    store.set_status(key_id, "disabled")
    client = _app(tmp_path).test_client()
    denied = client.post("/api/v1/remove-background", headers={"X-API-Key": token})
    unknown = client.post("/api/v1/remove-background", headers={"X-API-Key": "not-a-real-key"})
    assert denied.status_code == 401
    assert unknown.status_code == 401


def test_rate_limit_is_per_website(tmp_path, monkeypatch):
    monkeypatch.setattr("app.services.rate_limit.monotonic", lambda: 100.0)
    store = KeyStore(tmp_path / "keys.json")
    _, token = store.create("Shop C", 1)
    client = _app(tmp_path).test_client()
    first = client.post(
        "/api/v1/remove-background",
        data={"image": (_image(), "photo.jpg")},
        headers={"X-API-Key": token},
        content_type="multipart/form-data",
    )
    second = client.post(
        "/api/v1/remove-background",
        data={"image": (_image(), "photo.jpg")},
        headers={"X-API-Key": token},
        content_type="multipart/form-data",
    )
    assert first.status_code == 200
    assert second.status_code == 429
    assert second.headers["Retry-After"] == "60"
