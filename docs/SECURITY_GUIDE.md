# Security guide

This describes the controls in version 1.0.0. It is not a penetration-test certificate.

## WordPress

- Processing, restoration, automation, and settings actions require an authenticated administrator. Gallery changes also check `edit_post` on the product or attachment.
- Admin forms use nonces in addition to those capability checks.
- Custom access is through `admin-ajax.php` and `admin-post.php`. There is no public processing REST route.
- Product and attachment IDs are cast and checked against the current user’s capabilities before a gallery write.
- Background colors, models, and output formats are allowlisted in the backend. The plugin rejects a backend origin that includes credentials, a path, a query, or a fragment.
- Production backend URLs must be HTTPS on port 443. `http://127.0.0.1:5000` is accepted only when `OSBG_ALLOW_LOCAL_HTTP` is defined as true.
- The API client does not follow redirects, pins the resolved public IPv4 address, limits response size, and sends the API key only in the `X-API-Key` request header.
- Settings are stored in a WordPress option. That option is not encrypted. Prefer `define( 'OSBG_API_KEY', '...' );` in `wp-config.php` when the host allows it. The settings screen shows a masked value.
- Diagnostics pass text through the same redaction used for audit details. Do not paste a raw database dump into a ticket.
- Uninstall removes settings and does not delete product images, gallery history, or backup files.

## Python backend

- `hmac.compare_digest` compares SHA-256 digests of the expected and supplied keys, so a length mismatch does not short-circuit the comparison.
- An empty key and the placeholder `replace_with_secure_key` are rejected.
- `APP_ENV=production` refuses to start when the key is missing or still the placeholder, and forces Flask debug off.
- Uploads must be JPEG, PNG, or WebP. Pillow decodes the bytes. Pixel count and file size are capped.
- One inference is admitted at a time by default. A second request receives HTTP 429.
- Unhandled exceptions return a generic message. The server log keeps the traceback.
- Use `wsgi.py` with Gunicorn. Do not expose `run.py` on a public interface.

## What was not claimed

Bandit, PHPStan, PHPCS, `pip-audit`, Composer, and npm audits were not run. `pip check` reported no broken requirements on 17 December 2026. No tracked file was found to contain the production API key; `api_key.txt`, `.env`, and `production.env` are gitignored. Rotate any key that has been copied into a chat, shell history, or backup.
