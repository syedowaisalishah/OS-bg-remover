# Installation

## WordPress

1. Upload `os-ai-background-remover-v1.0.0.zip` from Plugins → Add New → Upload Plugin and activate it.
2. Open OS Background Remover → System Health and confirm WooCommerce and Action Scheduler are present.
3. Open Settings. Enter the backend origin (`https://your-api-host` with no path) and the API key, or define `OSBG_API_KEY` in `wp-config.php`.
4. For a backend on the same machine during development, the origin must be exactly `http://127.0.0.1:5000` and `wp-config.php` must contain `define( 'OSBG_ALLOW_LOCAL_HTTP', true );`.
5. Use Test Connection. Then process one image from Remove Background.
6. Leave automation disabled until that sample looks right. A dry scan under Bulk Processing does not change galleries.

The plugin does not include the Python service or model weights. Deactivating the plugin leaves images and history in place.

## Backend

See `ai-backend/DEPLOYMENT.md`. Install Python 3.10, the requirements file, and the BiRefNet General Lite weight into the rembg cache. Start Gunicorn from `wsgi.py` with one worker. Put a unique `BG_API_KEY` in the environment, not in the example file.
