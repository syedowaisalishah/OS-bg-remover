from io import BytesIO

from PIL import Image

from conftest import upload


def test_white_jpeg(submit):
    response = submit()
    assert response.status_code == 200
    assert response.mimetype == "image/jpeg"
    assert response.headers["Content-Disposition"].endswith('background-removed.jpg"')
    assert float(response.headers["X-Processing-Duration-Ms"]) >= 0
    with Image.open(BytesIO(response.data)) as result:
        assert result.format == "JPEG"
        assert result.size == (32, 24)
        assert result.getpixel((29, 10)) == (255, 255, 255)


def test_transparent_png(submit):
    response = submit(transparent="true", format="PNG")
    assert response.status_code == 200
    with Image.open(BytesIO(response.data)) as result:
        assert result.getpixel((29, 10))[3] == 0
        assert result.getpixel((5, 10)) == (200, 20, 30, 255)


def test_existing_alpha_is_preserved(submit):
    response = submit(upload(color=(200, 20, 30, 128)), background="transparent", format="PNG")
    with Image.open(BytesIO(response.data)) as result:
        assert result.getpixel((5, 10)) == (200, 20, 30, 128)


def test_resize_and_custom_background(submit):
    response = submit(width="40", height="40", background="#123456", format="PNG", padding="4")
    assert response.status_code == 200
    with Image.open(BytesIO(response.data)) as result:
        assert result.size == (40, 40)
        assert result.getpixel((5, 7)) == (18, 52, 86, 255)
        assert result.getpixel((5, 10)) == (200, 20, 30, 255)


def test_width_only_and_subject_centering(submit):
    response = submit(width="64", center_subject="true", background="transparent", format="PNG")
    assert response.status_code == 200
    with Image.open(BytesIO(response.data)) as result:
        assert result.size == (64, 48)
        assert result.getchannel("A").getbbox() == (16, 0, 48, 48)


def test_exif_orientation(submit):
    data = BytesIO()
    exif = Image.Exif()
    exif[274] = 6
    Image.new("RGB", (32, 24)).save(data, "JPEG", exif=exif)
    data.seek(0)
    response = submit((data, "input.jpg"), format="PNG")
    with Image.open(BytesIO(response.data)) as result:
        assert result.size == (24, 32)


def test_transparent_webp(submit):
    response = submit(upload(fmt="WEBP"), background="transparent", format="WEBP", compression="6")
    assert response.status_code == 200
    assert response.mimetype == "image/webp"
    with Image.open(BytesIO(response.data)) as result:
        assert result.size == (32, 24)
        assert result.getchannel("A").getextrema() == (0, 255)


def test_single_axis_resize_retains_other_canvas_dimension(submit):
    response = submit(width="64", maintain_aspect_ratio="false", background="transparent", format="PNG")
    assert response.status_code == 200
    with Image.open(BytesIO(response.data)) as result:
        assert result.size == (64, 24)
        assert result.getchannel("A").getbbox() == (16, 0, 32, 24)


def test_product_model_removes_faint_spill_and_shares_u2net_session(submit, app):
    service = app.extensions["background_remover"]
    manager = app.extensions["model_manager"]

    def inference(image, **kwargs):
        mask = Image.new("L", image.size, 100)
        mask.paste(240, (0, 0, 10, image.height))
        mask.paste(185, (10, 0, 20, image.height))
        return mask

    service.inference = inference
    raw = submit(model="u2net", background="transparent", format="PNG")
    clean = submit(model="u2net-product", background="transparent", format="PNG")
    assert raw.status_code == clean.status_code == 200
    with Image.open(BytesIO(raw.data)) as baseline, Image.open(BytesIO(clean.data)) as refined:
        assert baseline.getpixel((25, 0))[3] == 100
        assert refined.getpixel((25, 0))[3] == 0
        assert refined.getpixel((0, 0))[3] == 255
        assert 0 < refined.getpixel((15, 0))[3] < 255
    assert manager.is_loaded("u2net-product")
    manager.session_factory.assert_called_once_with("u2net", providers=["CPUExecutionProvider"])
