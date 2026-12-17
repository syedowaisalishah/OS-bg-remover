# Testing guide

Destructive WooCommerce tests run only with `OSBG_DISPOSABLE=1` and a WordPress path that contains `staging` or `disposable`. The blog title must be `OSBG Disposable Test`, and `wp-config.php` must define `OSBG_DISPOSABLE_SITE`.

## Runner

```bash
export OSBG_PHP=/usr/bin/php
export OSBG_WP_PATH=/absolute/path/to/staging/wordpress
export OSBG_WP_CLI=/usr/local/bin/wp
export OSBG_DISPOSABLE=1
export OSBG_MYSQL_BIN=/usr/bin/mariadb
export OSBG_MYSQL_SOCKET=/path/to/mysql.sock
./scripts/run-reliability-tests.sh
```

Without `OSBG_DISPOSABLE=1` the runner lints PHP, checks JavaScript, runs the Python backend tests except the real-model file, and scans the plugin tree for the local API key file. It does not create products.

The disposable suite is:

```bash
wp --path="$OSBG_WP_PATH" eval-file wordpress-plugin/os-ai-background-remover/tests/reliability-integration.php
```

It creates products, changes galleries, restores them, and deletes one unreferenced derivative attachment. Do not point it at a store that has real orders or customer images.

## What this machine ran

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
