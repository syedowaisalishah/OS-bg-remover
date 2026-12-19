# Testing guide

Destructive WooCommerce tests run only with `OSBG_DISPOSABLE=1` and a WordPress path that contains `staging` or `disposable`. The blog title must be `OSBG Disposable Test`, and `wp-config.php` must define `OSBG_DISPOSABLE_SITE`.

## Local checks

Install the [backend development dependencies](../CONTRIBUTING.md#get-oriented) and make PHP and Node.js available on your path. From the repository root:

```bash
./scripts/run-reliability-tests.sh
```

The runner checks PHP and JavaScript syntax and runs the fast Python tests. It looks for the backend environment in `ai-backend/.venv` and then `ai-backend/venv`. Set `OSBG_PHP` if your PHP executable is outside your path. The runner scans for a legacy local API key only when an `api_key.txt` value is available.

## Disposable WooCommerce suite

```bash
OSBG_DISPOSABLE=1 \
OSBG_WP_PATH=/absolute/path/to/staging/wordpress \
OSBG_WP_CLI=/usr/local/bin/wp \
./scripts/run-reliability-tests.sh
```

The suite creates products, changes galleries, restores them, and deletes one unreferenced derivative attachment. Run it on a disposable site with synthetic products and images.

## Historical release validation

| Check | Result |
|---|---|
| PHP syntax of plugin files | Passed, using PHP 8.1.2 |
| `assets/js/queue.js` syntax | Passed |
| Python backend tests, excluding `test_real_model.py` | 37 passed |
| Disposable reliability suite | 67 passed, 0 failed, 0 skipped |
| Synthetic queue measurement | 5,000 inserts in 944 ms, next-job query 21 ms, peak memory delta 2 MB |
| Real BiRefNet image through WordPress | Passed in 46.59 s. Corner pixel was 255,255,255. Original checksum unchanged. Peak PHP memory 128.6 MB |
| Physical backup write and corrupt file | Stored, verified, then detected as corrupt |
| Database dump and re-import | Passed on the disposable database |
| Uploads archive checksums | 5 files matched. The live uploads tree was not overwritten |
| Secret scan of the plugin tree | No match for `api_key.txt` |

Separate timed scans of 100 and 1,000 WooCommerce products were not run. The suite created 20 simple products plus one shared product and one variable product.

## Real image command shape

Start the backend with a disposable key that is not the production key. Point the plugin at `http://127.0.0.1:5000` only when `OSBG_ALLOW_LOCAL_HTTP` is true. Clear the saved key after the request. The health check used here returned `{"status":"healthy","model":"birefnet-general-lite","device":"CPU"}`.
