from io import BytesIO
from unittest.mock import Mock

import pytest
from PIL import Image

from app.main import create_app
from app.services.model_manager import ModelManager

KEY = "test-only-key"


@pytest.fixture
def app():
    factory = Mock(return_value=object())

    def inference(image, *, session, only_mask):
        assert only_mask
        mask = Image.new("L", image.size)
        mask.paste(255, (0, 0, image.width // 2, image.height))
        return mask

    return create_app(
        {"TESTING": True, "BG_API_KEY": KEY, "DEFAULT_MODEL": "u2netp", "MAX_IMAGE_PIXELS": 10_000},
        model_manager=ModelManager(session_factory=factory),
        inference=inference,
    )


@pytest.fixture
def client(app):
    return app.test_client()


def upload(size=(32, 24), fmt="PNG", color=(200, 20, 30, 255)):
    data = BytesIO()
    Image.new("RGBA", size, color).save(data, fmt)
    data.seek(0)
    return data, "upload.bin"


@pytest.fixture
def submit(client):
    def post(image=True, **params):
        if image is True:
            image = upload()
        if image is not None:
            params["image"] = image
        return client.post(
            "/api/v1/remove-background",
            data=params,
            headers={"X-API-Key": KEY},
            content_type="multipart/form-data",
        )

    return post
