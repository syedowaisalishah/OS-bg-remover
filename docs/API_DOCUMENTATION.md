# Backend API

Use the backend origin as the base URL. Send the configured API key in the `X-API-Key` header for protected endpoints.

## Endpoints

| Method | Path | Access | Response |
| --- | --- | --- | --- |
| GET | `/` | Public | App name, version, and running status |
| GET | `/api/v1/health` | Public | Model readiness, configured model, and device |
| GET | `/api/v1/models` | Public | Available models and the configured default |
| GET | `/api/v1/auth` | API key | `204` when the key is valid, `401` otherwise |
| POST | `/api/v1/remove-background` | API key | Encoded JPEG, PNG, or WebP |

## Remove a background

Send a `multipart/form-data` request with one JPEG, PNG, or WebP in the `image` field. The default file limit is 10 MiB and the default decoded-image limit is 25 million pixels. Specify `background=transparent` with `format=PNG` or `format=WEBP` for a cutout. The other options cover model selection, output dimensions, quality, centering, and padding. See the [complete option list and request examples](../ai-backend/README.md#rest-api).

Successful responses include `Content-Type`, an attachment filename, and `X-Processing-Duration-Ms`. Errors return JSON with an error code and message.

| Condition | Status |
| --- | --- |
| Missing or invalid API key | 401 `UNAUTHORIZED` |
| Missing file | 400 |
| Upload or image over the configured limit | 413 |
| Unsupported media type | 415 |
| Invalid processing option | 422 |
| Concurrency or rate limit reached | 429 with `Retry-After` |
| Selected model unavailable | 503 |

The WordPress client expects a direct HTTPS origin and rejects redirects and private or reserved addresses. The [local Compose stack](LOCAL_DEVELOPMENT.md) explicitly permits its loopback origin.
