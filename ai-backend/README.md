# OS AI Background Remover API

A self-hosted Flask API for removing image backgrounds on a Linux CPU. Rembg runs U²-Net and BiRefNet models through ONNX Runtime. Pillow validates the input and renders the result. See the [project README](../README.md) for the WordPress plugin and [license scope](../LICENSE.md) for licensing details.

## Local setup

From the project root:

```bash
cd ai-backend
python3.11 -m venv .venv   # first install only
source .venv/bin/activate
python -m pip install -r requirements-dev.txt
```

For runtime-only installations, use `requirements.txt`. The dependency uses the installed Rembg package. The sibling Rembg checkout supplies reference code and an integration test image.

For a fresh installation with no local environment file or externally managed key, run this from `ai-backend`. It creates `.env` exclusively with permissions `0600` and keeps the key out of stdout.

```bash
python - <<'PY'
import os
import secrets
from pathlib import Path

template = Path(".env.example").read_text()
with os.fdopen(os.open(".env", os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), "w") as env:
    env.write(template.replace("replace_with_secure_key", secrets.token_urlsafe(48), 1))
PY
```

```bash
python run.py
```

Flask serves local development traffic at `http://127.0.0.1:5000`. Process environment variables take precedence over `.env`. Keep the key server-side. The protected endpoint rejects empty, placeholder and incorrect keys. The API sends no CORS allowances.

| Variable | Default | Purpose |
|---|---|---|
| `APP_NAME`, `APP_VERSION`, `APP_ENV` | See `.env.example` | Application identity and environment label |
| `APP_HOST`, `APP_PORT` | `127.0.0.1`, `5000` | Development and Gunicorn bind address |
| `BG_API_KEY` | Empty | API credential |
| `DEFAULT_MODEL` | `u2netp` | Default inference and readiness model |
| `U2NET_HOME` | `~/.u2net` | Rembg weights directory, subject to Rembg's `XDG_DATA_HOME` fallback |
| `MAX_UPLOAD_MB` | `10` | Maximum file in MiB. Request limit adds 64 KiB for multipart framing |
| `MAX_IMAGE_PIXELS` | `25000000` | Pixel limit for both decoded input and output canvas |
| `DEFAULT_BACKGROUND` | `"#FFFFFF"` | Quote colors in `.env` |
| `DEFAULT_OUTPUT_FORMAT`, `DEFAULT_OUTPUT_QUALITY` | `JPEG`, `95` | Encoding defaults |
| `MAX_CONCURRENT_REQUESTS` | `1` | Processing slots per process |
| `MODEL_CACHE_SIZE` | `1` | Least-recently-used session cache per process |
| `OMP_NUM_THREADS` | `2` | ONNX Runtime threads per inference |
| `WARMUP_DEFAULT_MODEL` | Unset | Set to `1` to load the default session when Gunicorn starts |
| `REQUEST_TIMEOUT` | `180` | Gunicorn worker silence timeout in seconds |
| `GUNICORN_THREADS` | `2` | HTTP threads in the single Gunicorn worker |

## Architecture and models

Blueprints expose liveness, readiness, model discovery and image processing. The upload route authenticates before parsing the body, then acquires a processing slot. The service checks the file content, decodes the image, applies EXIF orientation and asks Rembg for a foreground mask. Pillow combines the mask with existing alpha, then renders the requested background and canvas without stretching the subject. The HTTP handler returns the encoded bytes directly. Werkzeug may spool large multipart uploads to OS temporary files, which it closes when the request ends. Only the local CLI writes persistent images.

ONNX Runtime runs on CPU. U²-Net Lite reuses inference buffers, while larger models release those allocations between requests. The model manager serializes initialization and reuses sessions in the same process. Run `python -m app.models_cli` to download and verify the default weights before starting the service, or pass explicit model names to prepare additional models. Model discovery does not initialize sessions.

| Model | Profile |
|---|---|
| `u2netp` | Fastest on CPU, default |
| `u2net-product` | Full U²-Net with tighter masks for opaque products |
| `u2net` | Full U²-Net |
| `birefnet-general-lite` | Higher-detail BiRefNet model |
| `birefnet-general` | High quality, higher resource use |

## REST API

| Method and path | Result |
|---|---|
| `GET /` | Application name, version and running status |
| `GET /api/v1/health` | Default model readiness and CPU device. A cached model stays healthy while requests are processing |
| `GET /api/v1/auth` | Checks `X-API-Key` without allocating an inference slot. Returns 204 for a valid key or 401 otherwise |
| `GET /api/v1/models` | Available names and descriptions, plus `default_model` |
| `POST /api/v1/remove-background` | Binary output with `Content-Type`, attachment filename and `X-Processing-Duration-Ms` |

Send `X-API-Key` on processing requests. Submit `multipart/form-data` with these fields.

| Field | Default | Accepted values and behavior |
|---|---|---|
| `image` | Required | Single-frame JPEG, PNG or WebP. The backend validates actual content |
| `background` | `#FFFFFF` | Six-digit hex color or `transparent` |
| `transparent` | `false` | `true` forces transparency. Select PNG or WebP with either transparency option |
| `format` | `JPEG` | JPEG (or JPG), PNG or WebP |
| `quality` | `95` | Integer 1–100, used for JPEG and WebP |
| `model` | `DEFAULT_MODEL` | Any model listed above |
| `width`, `height` | Original | Positive integers up to 16,383, subject to the output pixel limit |
| `maintain_aspect_ratio` | `true` | With one requested dimension, derive the other proportionally. Set false to retain the unspecified original dimension plus padding. The subject always fits proportionally |
| `center_subject` | `false` | Center the visible subject using its alpha bounds |
| `padding` | `0` | Pixels on each edge. Requested dimensions include padding |
| `compression` | Encoder default | 0–9. PNG uses the level directly, WebP maps it to 0–6, and JPEG enables optimization for nonzero values |

Boolean fields accept `true`, `false`, `1`, or `0`. When both dimensions are supplied, the result uses that exact canvas and fits the image inside it. With default options, output dimensions match the EXIF-corrected image. JPEG is lossy, so pixels near subject edges can differ slightly from the chosen background color. Use PNG for exact color values.

```bash
mkdir -p uploads outputs
# Put a test JPEG in uploads/input.jpg before the POST examples.
curl --fail-with-body http://127.0.0.1:5000/
curl --fail-with-body http://127.0.0.1:5000/api/v1/health
curl --fail-with-body http://127.0.0.1:5000/api/v1/models
read -rsp 'API key: ' BG_API_KEY; printf '\n'
curl --fail --silent --show-error \
  -H @<(printf 'X-API-Key: %s\n' "$BG_API_KEY") \
  -F 'image=@uploads/input.jpg' -F 'background=#FFFFFF' -F 'format=JPEG' \
  http://127.0.0.1:5000/api/v1/remove-background -o outputs/api-result.jpg
curl --fail --silent --show-error \
  -H @<(printf 'X-API-Key: %s\n' "$BG_API_KEY") \
  -F 'image=@uploads/input.jpg' -F 'background=transparent' -F 'format=PNG' \
  http://127.0.0.1:5000/api/v1/remove-background -o outputs/api-transparent.png
curl --fail --silent --show-error \
  -H @<(printf 'X-API-Key: %s\n' "$BG_API_KEY") \
  -F 'image=@uploads/input.jpg' -F 'background=#204060' -F 'format=PNG' \
  -F 'width=640' -F 'height=640' -F 'padding=24' \
  http://127.0.0.1:5000/api/v1/remove-background -o outputs/api-custom.png
unset BG_API_KEY
```

Errors use `{"success":false,"error":{"code":"…","message":"…"}}`. Common responses are 400 for missing or malformed input, 401 for authentication, 413 for input size limits, 415 for unsupported media, 422 for invalid parameters, 429 for a busy processor, 500 for unexpected errors and 503 for model initialization failures. Honor `Retry-After` on 429.

## Tests

```bash
python -m pytest -q -m 'not integration'
```

The fast suite substitutes model inference and tests decoding, compositing, and API behavior. The real-model tests use the upstream Rembg sample images and cached U²-Net Lite and BiRefNet General Lite weights. From `ai-backend/`, clone the sibling checkout once and prefetch the models.

```bash
git clone --depth 1 https://github.com/danielgatis/rembg.git ../rembg
python -m app.models_cli u2netp birefnet-general-lite
RUN_REAL_MODEL_TESTS=1 python -m pytest -q -m integration
```

For a standalone smoke test, put a sample photo at `uploads/input.jpg` and run `python test.py`. It prints the duration, dimensions, and output file size and saves `outputs/result.jpg`.

## Deployment

### Standalone Gunicorn

```bash
APP_ENV=production gunicorn -c gunicorn.conf.py passenger_wsgi:application
```

Gunicorn starts one worker with two HTTP threads and one processing slot. A second request reaching Flask during inference can receive 429. The Gunicorn timeout monitors worker silence in threaded mode. Set both the reverse proxy's upstream read timeout and the WordPress HTTP timeout to accommodate cold startup and CPU inference. A proxy timeout ends the HTTP wait while any active native inference finishes in the worker. Set `GUNICORN_THREADS=1` for a synchronous worker that Gunicorn can restart on timeout, with incoming requests queued before Flask.

Forward `https://ai.example.com` to the local bind using Apache or Nginx. Apply upload size, upload time and queue limits at the proxy. For example, configure Nginx's `client_max_body_size` to `11m` for the default 10 MiB upload limit and set `proxy_read_timeout` to the measured startup and inference budget. Logs go to stdout/stderr for the process supervisor to collect. Run the process as an unprivileged service account with access to its model cache. [Gunicorn settings](https://gunicorn.org/reference/settings/#timeout)

### cPanel Passenger

Register the backend directory as the application root on a subdomain with a compatible Passenger Python application environment. Install Python 3.10 and requirements in the interpreter that Passenger uses. The startup file is `passenger_wsgi.py` and the callable is `application`. Configure `BG_API_KEY`, `APP_ENV=production`, thread limits and the cache path through the host's environment controls or a private `.env` outside any public document root. Enable HTTPS and restart the app after configuration changes.

Passenger owns the socket, process count and timeouts, so the Gunicorn settings do not apply. Request a one-process application pool initially and verify worker memory, CPU quota, upload limits and timeout settings with the host. Use standalone Gunicorn if the Passenger environment cannot give the model sufficient resources. [cPanel Application Manager](https://docs.cpanel.net/cpanel/software/application-manager/)

### Docker

```bash
docker build -t os-bg-remover .
docker volume create os-bg-models
docker run --rm --env-file ./production.env -p 127.0.0.1:5000:5000 \
  --mount source=os-bg-models,target=/models os-bg-remover
```

Create `production.env` with restrictive permissions and an unquoted `BG_API_KEY` assignment for Docker. If setting `DEFAULT_BACKGROUND` in that file, write `DEFAULT_BACKGROUND=#FFFFFF`. The image uses an unprivileged UID 10001, a writable model cache and the same Gunicorn entry point. Provision cache ownership for bind mounts and existing volumes.

## Troubleshooting

- **401** — Check that the API process and WordPress use the same key and that the proxy forwards `X-API-Key`.
- **413** — Check file size, decoded pixel count and proxy body limits independently.
- **503 on health** — Check private server logs, cache permissions, weight integrity and available RAM. First startup can be slower than later requests.
- **Timeout or worker killed** — Measure peak worker RSS and inference time with representative images. Use one worker, one processing slot and a cache size of one to start. The upstream car sample test peaked at about 5.9 GiB of worker RSS with Lite on the development machine. Budget additional RAM for the OS, other services and larger images, and measure on the target host.
- **Unreadable saved result** — Check the status and content type before saving. Error bodies are JSON.

## WordPress integration

Have PHP send file bytes in multipart requests over HTTPS and keep the key on the server. Accept the response only after checking the HTTP status and expected image MIME type. Use the response filename extension when creating a WordPress attachment. Keep backup, restoration and duplicate detection on the WordPress side. Queue bulk requests with low concurrency and back off on 429 or transient 503 responses.

## Open source

Rembg is MIT-licensed. Its upstream checkout retains the license notice in `../rembg/LICENSE.txt`. Keep required license notices when redistributing dependencies or model weights, and review the terms for the particular weights you distribute. [Rembg](https://github.com/danielgatis/rembg)
