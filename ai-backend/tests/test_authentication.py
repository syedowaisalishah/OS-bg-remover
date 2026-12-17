import pytest


@pytest.mark.parametrize("headers", [{}, {"X-API-Key": "invalid"}])
def test_missing_or_invalid_key(client, headers):
    response = client.post("/api/v1/remove-background", headers=headers)
    assert response.status_code == 401
    assert response.json["error"]["code"] == "UNAUTHORIZED"


@pytest.mark.parametrize("key", ["", "   ", "replace_with_secure_key"])
def test_unconfigured_key(app, client, key):
    app.config["BG_API_KEY"] = key
    response = client.post("/api/v1/remove-background", headers={"X-API-Key": key})
    assert response.status_code == 401


def test_cors_headers_absent(client):
    response = client.get("/", headers={"Origin": "https://example.invalid"})
    assert "Access-Control-Allow-Origin" not in response.headers
