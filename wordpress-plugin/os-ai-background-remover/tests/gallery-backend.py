"""Local HTTP contract fixture for the disposable WooCommerce integration suite."""
from io import BytesIO
from flask import Flask, jsonify, request, send_file
from PIL import Image

app = Flask(__name__)

@app.post("/api/v1/remove-background")
def process():
    if request.headers.get("X-API-Key") != "osbg-local-test-key":
        return "", 401
    image = Image.open(request.files["image"].stream).convert("RGB")
    if image.getpixel((0, 0))[0] > 200:
        return jsonify(error={"code": "INVALID_IMAGE"}), 400
    assert request.form["background"] == "#ffffff"
    assert request.form["format"] == "JPEG"
    assert request.form["quality"] == "95"
    result = BytesIO()
    Image.new("RGB", image.size, "white").save(result, "JPEG")
    result.seek(0)
    return send_file(result, mimetype="image/jpeg")

if __name__ == "__main__":
    app.run(host="127.0.0.1", port=5000)
