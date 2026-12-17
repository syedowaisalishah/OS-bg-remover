# Security audit — 1.0.0

Date: 17 December 2026. Scope: the WordPress plugin and the Flask backend in this repository. No production host was reviewed.

## Findings

| Severity | Issue | Result |
|---|---|---|
| Medium | Production could start with the placeholder API key if `APP_ENV=production` was set and the example value was left in place. | Fixed. `create_app` raises `RuntimeError` before serving. Test: `test_production_rejects_placeholder_key`. |
| Low | `compare_digest` on raw key bytes returns early when the lengths differ, which can leak the key length. | Fixed. The comparison uses SHA-256 digests of both strings. Authentication tests passed. |
| Informational | The API key in the WordPress settings option is not encrypted. | Unchanged. `OSBG_API_KEY` in `wp-config.php` is supported. The settings screen and diagnostics mask or redact the value. |
| Informational | `dbDelta` can warn that the `priority_ready` index already exists on reactivation. | Unchanged. Migration test kept the existing job row. |
| Informational | Dependency CVE scanning with `pip-audit`, Composer, npm, Bandit, PHPStan, and PHPCS was not run. | `pip check` found no broken requirements. Flask 3.1.3, Werkzeug 3.1.9, Pillow 12.3.0, Gunicorn 27.0.1, and onnxruntime 1.23.2 are the pinned versions. |

No critical or high issue was left open in the code that was inspected.

## Checks that held

- Image processing requires a capability plus a nonce. Gallery writes also check `edit_post`.
- The backend origin cannot include a path, query, user, or fragment. Redirects are disabled. Non-loopback hosts must resolve to public IPv4.
- Uploads are decoded with Pillow and limited by size and pixel count.
- Uninstall does not delete customer images or restoration tables.
- Source search found the placeholder key only in the example, tests, and the code that rejects it. `api_key.txt`, `.env`, and `production.env` are gitignored. Their values were not printed.

## Not tested

Request smuggling, TLS configuration, host file permissions, and a public unauthenticated scan of a deployed site.
