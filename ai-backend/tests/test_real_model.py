import os
from io import BytesIO
from pathlib import Path

import pytest
from PIL import Image

from app.config import BASE_DIR
from app.main import create_app


@pytest.mark.integration
@pytest.mark.parametrize("model", ["u2netp", "birefnet-general-lite"])
def test_real_model_cutout(model):
    if os.getenv("RUN_REAL_MODEL_TESTS") != "1":
        pytest.skip("Set RUN_REAL_MODEL_TESTS=1 to run cached model inference.")
    app = create_app({"BG_API_KEY": "integration-test-only", "DEFAULT_MODEL": model})
    cache = Path(os.getenv("U2NET_HOME", "~/.u2net")).expanduser()
    assert (cache / f"{model}.onnx").is_file(), "Install the model weights in the cache first."
    sample = BASE_DIR.parent / "rembg/examples/car-1.jpg"
    assert sample.is_file(), "The upstream Rembg sample image is required."
    client = app.test_client()
    assert client.get("/api/v1/health").status_code == 200
    with sample.open("rb") as source:
        response = client.post(
            "/api/v1/remove-background",
            headers={"X-API-Key": "integration-test-only"},
            data={"image": (source, "sample.jpg"), "background": "transparent", "format": "PNG"},
        )
    assert response.status_code == 200
    assert response.mimetype == "image/png"
    with Image.open(sample) as original, Image.open(BytesIO(response.data)) as result:
        assert result.size == original.size
        alpha = result.getchannel("A")
        assert alpha.getextrema() == (0, 255)
        histogram = alpha.histogram()
        assert histogram[0] > 100 and histogram[255] > 100
