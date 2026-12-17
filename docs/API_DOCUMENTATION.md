# Backend API

Base URL is the origin saved in WordPress, with no path. Authentication for image processing is the `X-API-Key` header.

## GET /

Returns JSON with `"status": "running"`. No API key.

## GET /api/v1/health

Returns `"status": "healthy"` when the process is up, or 503 with `unhealthy` or `busy` when it cannot accept work. No API key. The body includes the configured model name and device. It does not include the API key.

## GET /api/v1/models

Lists model identifiers the process was built to accept. The default is `birefnet-general-lite`. No API key.

## POST /api/v1/remove-background

Requires a valid API key. Body is `multipart/form-data` with an `image` file. Optional fields are validated against the backend allowlist: background color, model, output format, and JPEG quality.

| Condition | Status |
|---|---|
| Missing or wrong key, or the placeholder key | 401 `UNAUTHORIZED` |
| Not multipart | 415 |
| Missing file | 400 |
| File or pixel count over the limit | 413 |
| Another inference is already running | 429 `PROCESSING_BUSY` |
| Success | 200 with `image/jpeg`, `image/png`, or `image/webp` |

The WordPress client refuses to follow redirects and rejects hostnames that resolve to private or reserved addresses, except the explicit loopback development origin.
